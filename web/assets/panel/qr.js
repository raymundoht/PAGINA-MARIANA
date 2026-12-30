"use strict";

// Código QR (ISO 18004): modo de bytes, corrección M, versiones 1 a 12. Se dibuja aquí mismo
// para no mandar el link personal a ningún servicio externo.
const codigoQr = (texto) => {
    const datos = new TextEncoder().encode(texto);
    // Por versión: bytes de corrección por bloque y número de bloques.
    const CORRECCION = [, 10, 16, 26, 18, 24, 16, 18, 22, 22, 26, 30, 22];
    const BLOQUES = [, 1, 1, 1, 2, 2, 4, 4, 4, 5, 5, 5, 8];
    const totalModulos = (v) => {
        let n = (16 * v + 128) * v + 64;
        if (v >= 2) {
            const a = Math.floor(v / 7) + 2;
            n -= (25 * a - 10) * a - 55 + (v >= 7 ? 36 : 0);
        }
        return n;
    };
    const capacidad = (v) => Math.floor(totalModulos(v) / 8) - CORRECCION[v] * BLOQUES[v];
    let version = 1;
    while (version <= 12 && 4 + (version < 10 ? 8 : 16) + datos.length * 8 > capacidad(version) * 8) version++;
    if (version > 12) throw new RangeError("El link es demasiado largo para el código.");

    const bits = [];
    const agregar = (valor, largo) => { for (let i = largo - 1; i >= 0; i--) bits.push((valor >>> i) & 1); };
    agregar(4, 4);
    agregar(datos.length, version < 10 ? 8 : 16);
    datos.forEach((byte) => agregar(byte, 8));
    agregar(0, Math.min(4, capacidad(version) * 8 - bits.length));
    agregar(0, (8 - bits.length % 8) % 8);
    for (let relleno = 0xEC; bits.length < capacidad(version) * 8; relleno ^= 0xEC ^ 0x11) agregar(relleno, 8);
    const bytes = Array.from({ length: bits.length / 8 }, (_, i) => Number.parseInt(bits.slice(i * 8, i * 8 + 8).join(""), 2));

    // Reed-Solomon en GF(256)
    const por = (x, y) => {
        let z = 0;
        for (let i = 7; i >= 0; i--) z = (z << 1) ^ ((z >>> 7) * 0x11D) ^ (((y >>> i) & 1) * x);
        return z;
    };
    const grado = CORRECCION[version];
    const divisor = Array(grado).fill(0);
    divisor[grado - 1] = 1;
    for (let i = 0, raiz = 1; i < grado; i++, raiz = por(raiz, 2)) {
        for (let j = 0; j < grado; j++) divisor[j] = por(divisor[j], raiz) ^ (divisor[j + 1] ?? 0);
    }
    const resto = (bloque) => bloque.reduce((r, byte) => {
        const factor = byte ^ r[0];
        return [...r.slice(1), 0].map((x, i) => x ^ por(divisor[i], factor));
    }, Array(grado).fill(0));

    const nBloques = BLOQUES[version];
    const totalBytes = Math.floor(totalModulos(version) / 8);
    const cortos = nBloques - totalBytes % nBloques;
    const largoCorto = Math.floor(totalBytes / nBloques) - grado;
    const bloques = [];
    for (let i = 0, k = 0; i < nBloques; i++) {
        const largo = largoCorto + (i < cortos ? 0 : 1);
        bloques.push(bytes.slice(k, k += largo));
    }
    const finales = [];
    for (let i = 0; i <= largoCorto; i++) bloques.forEach((b) => { if (i < b.length) finales.push(b[i]); });
    const restos = bloques.map(resto);
    for (let i = 0; i < grado; i++) restos.forEach((r) => finales.push(r[i]));

    // Dibujo
    const lado = version * 4 + 17;
    const m = Array.from({ length: lado }, () => Array(lado).fill(false));
    const fijo = Array.from({ length: lado }, () => Array(lado).fill(false));
    const poner = (x, y, v) => { m[y][x] = Boolean(v); fijo[y][x] = true; };
    for (let i = 0; i < lado; i++) { poner(6, i, i % 2 === 0); poner(i, 6, i % 2 === 0); }
    [[3, 3], [lado - 4, 3], [3, lado - 4]].forEach(([cx, cy]) => {
        for (let dy = -4; dy <= 4; dy++) for (let dx = -4; dx <= 4; dx++) {
            const d = Math.max(Math.abs(dx), Math.abs(dy)), x = cx + dx, y = cy + dy;
            if (x >= 0 && x < lado && y >= 0 && y < lado) poner(x, y, d !== 2 && d !== 4);
        }
    });
    if (version > 1) {
        const cuantos = Math.floor(version / 7) + 2;
        const paso = Math.ceil((version * 4 + 4) / (cuantos * 2 - 2)) * 2;
        const centros = [6];
        for (let p = lado - 7; centros.length < cuantos; p -= paso) centros.splice(1, 0, p);
        centros.forEach((cx, i) => centros.forEach((cy, j) => {
            if ((i === 0 && j === 0) || (i === 0 && j === cuantos - 1) || (i === cuantos - 1 && j === 0)) return;
            for (let dy = -2; dy <= 2; dy++) for (let dx = -2; dx <= 2; dx++) poner(cx + dx, cy + dy, Math.max(Math.abs(dx), Math.abs(dy)) !== 1);
        }));
    }
    const formato = (mascara) => {
        let r = mascara; // Corrección M = 00
        for (let i = 0; i < 10; i++) r = (r << 1) ^ ((r >>> 9) * 0x537);
        const f = ((mascara << 10) | r) ^ 0x5412, bit = (i) => (f >>> i) & 1;
        for (let i = 0; i <= 5; i++) poner(8, i, bit(i));
        poner(8, 7, bit(6)); poner(8, 8, bit(7)); poner(7, 8, bit(8));
        for (let i = 9; i < 15; i++) poner(14 - i, 8, bit(i));
        for (let i = 0; i < 8; i++) poner(lado - 1 - i, 8, bit(i));
        for (let i = 8; i < 15; i++) poner(8, lado - 15 + i, bit(i));
        poner(8, lado - 8, true);
    };
    formato(0);
    if (version >= 7) {
        let r = version;
        for (let i = 0; i < 12; i++) r = (r << 1) ^ ((r >>> 11) * 0x1F25);
        const v = (version << 12) | r;
        for (let i = 0; i < 18; i++) {
            const a = lado - 11 + i % 3, b = Math.floor(i / 3);
            poner(a, b, (v >>> i) & 1); poner(b, a, (v >>> i) & 1);
        }
    }
    let i = 0;
    for (let derecha = lado - 1; derecha >= 1; derecha -= 2) {
        if (derecha === 6) derecha = 5;
        for (let vertical = 0; vertical < lado; vertical++) for (let j = 0; j < 2; j++) {
            const x = derecha - j, y = ((derecha + 1) & 2) === 0 ? lado - 1 - vertical : vertical;
            if (!fijo[y][x] && i < finales.length * 8) { m[y][x] = Boolean((finales[i >>> 3] >>> (7 - (i & 7))) & 1); i++; }
        }
    }
    // Se elige la máscara más pareja y con menos zonas lisas, para que la cámara lea fácil.
    const MASCARAS = [(x, y) => (x + y) % 2, (x, y) => y % 2, (x) => x % 3, (x, y) => (x + y) % 3,
        (x, y) => (Math.floor(x / 3) + Math.floor(y / 2)) % 2, (x, y) => x * y % 2 + x * y % 3,
        (x, y) => (x * y % 2 + x * y % 3) % 2, (x, y) => ((x + y) % 2 + x * y % 3) % 2];
    const enmascarar = (k) => { for (let y = 0; y < lado; y++) for (let x = 0; x < lado; x++) if (!fijo[y][x] && MASCARAS[k](x, y) === 0) m[y][x] = !m[y][x]; };
    const castigo = () => {
        let total = 0, oscuros = 0;
        const lineas = [...m, ...m.map((_, x) => m.map((fila) => fila[x]))].map((l) => l.map(Number).join(""));
        lineas.forEach((l) => {
            (l.match(/0{5,}|1{5,}/g) ?? []).forEach((s) => { total += s.length - 2; });
            total += 40 * (l.match(/(?=00001011101|10111010000)/g) ?? []).length;
        });
        for (let y = 0; y < lado; y++) for (let x = 0; x < lado; x++) {
            oscuros += m[y][x];
            if (x && y && m[y][x] === m[y - 1][x] && m[y][x] === m[y][x - 1] && m[y][x] === m[y - 1][x - 1]) total += 3;
        }
        return total + 10 * Math.floor(Math.abs(oscuros / lado ** 2 - 0.5) * 20);
    };
    let mejor = 0, minimo = Infinity;
    for (let k = 0; k < 8; k++) {
        enmascarar(k); formato(k);
        const c = castigo();
        if (c < minimo) { minimo = c; mejor = k; }
        enmascarar(k);
    }
    enmascarar(mejor); formato(mejor);

    const margen = 4;
    const trazo = m.flatMap((fila, y) => fila.map((v, x) => (v ? `M${x + margen} ${y + margen}h1v1h-1z` : ""))).join("");
    return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${lado + margen * 2} ${lado + margen * 2}" shape-rendering="crispEdges" role="img" aria-label="Código QR de tu link personal"><path fill="#fff" d="M0 0h${lado + margen * 2}v${lado + margen * 2}H0z"/><path fill="#15171A" d="${trazo}"/></svg>`;
};
