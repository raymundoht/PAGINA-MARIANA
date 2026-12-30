"""Genera la muestra de GitHub Pages desde el servidor local con datos de prueba.

Uso: python3 herramientas/exportar_muestra.py   (con el servidor local encendido)
Solo úsalo con citas inventadas: lo que haya en la base local queda público.
"""
import hashlib, html, http.cookiejar, json, re, shutil, subprocess, urllib.parse, urllib.request
from pathlib import Path

RAIZ = Path(__file__).resolve().parent.parent
LOCAL = 'http://127.0.0.1:8080/'
PUBLICA = 'https://raymundoht.github.io/PAGINA-MARIANA/'
FOTO_REFERENCIA = '../web/fotos/trabajo/sillas/t114.webp'  # Sustituye las fotos subidas, que son privadas.
MESES = {'2026-12', *(f'2027-0{m}' for m in range(1, 8))}

abrir = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
leer = lambda ruta, datos=None: abrir.open(LOCAL + ruta, datos, timeout=20).read().decode()
version = hashlib.sha1((RAIZ / 'muestra/muestra.js').read_bytes()).hexdigest()[:8]
SIN_BUSCADORES = '<meta name="robots" content="noindex,nofollow">'

# ---- Página pública
PAGINAS = {'es': 'index.html', 'en': 'en.html', 'fr': 'fr.html'}
for idioma, archivo in PAGINAS.items():
    p = leer('?lang=' + idioma)
    p = re.sub(r'http://127\.0\.0\.1:8080/\?lang=(\w\w)', lambda m: PUBLICA + PAGINAS[m[1]].replace('index.html', ''), p)
    p = p.replace(LOCAL + 'fotos/', PUBLICA + 'web/fotos/').replace(LOCAL, PUBLICA)
    p = re.sub(r'href="\?lang=(\w\w)"', lambda m: f'href="{PAGINAS[m[1]]}"', p)
    p = re.sub(r'(["\'])(\./)?(assets|fotos)(\\?/)', r'\1\2web\4\3\4', p)
    p = p.replace('<head>', f'<head>\n    {SIN_BUSCADORES}\n    <script src="muestra/muestra.js?v={version}"></script>', 1)
    (RAIZ / archivo).write_text(p)

sedes = json.loads(leer('api/sedes.php'))
dias = {}
for sede in sedes['sedes']:
    for mes in sorted(MESES) if sede['estancias'] else []:
        for tamano in ('chico', 'mediano', 'grande', 'nose'):
            libres = json.loads(leer(f"api/disponibilidad.php?sede={sede['id']}&mes={mes}&tamano={tamano}"))['dias']
            if libres:
                dias[f"{sede['id']}|{mes}|{tamano}"] = libres
(RAIZ / 'muestra/datos.json').write_text(json.dumps({'sedes': sedes, 'dias': dias}, ensure_ascii=False, separators=(',', ':')))

# ---- Panel
llave = subprocess.run(['php', '-r', "require 'web/app/seguridad.php'; echo llave_de(conectar(configuracion()['db']), 1);"],
                       cwd=RAIZ, capture_output=True, text=True, check=True).stdout.strip()
assert re.fullmatch('[0-9a-f]{64}', llave)
leer('panel/entrar.php?llave=' + llave)
csrf = re.search(r'name="(\w+)" value="([0-9a-f]+)"', leer('panel/nueva.php'))

def clave(destino):
    """Página y parámetros que cambian lo que se ve, o None si no va en la muestra."""
    u = urllib.parse.urlsplit(destino)
    pagina = u.path.rsplit('/', 1)[-1] or 'index.php'
    q = dict(urllib.parse.parse_qsl(u.query))
    if pagina not in {'index.php', 'calendario.php', 'lugares.php', 'nueva.php', 'reagendar.php', 'avisos.php'}:
        return None
    if 'cita' in q:
        q.pop('vista', None)
    if u.fragment == 'mes' and q.get('dia', '')[:7] not in {'', '2026-12', '2027-01'}:
        q.pop('dia')  # Los viajes lejanos abren su mes, sin una página por cada día.
    mes = q.get('mes') or q.get('dia', '')[:7]
    if mes and mes not in MESES or q.get('dia', '2027-01')[:7] not in {'2026-12', '2027-01'}:
        return None
    return pagina, tuple(sorted(q.items()))

def archivo(c):
    partes = [c[0][:-4]] + [f'{k}-{v}' for k, v in c[1]]
    return re.sub(r'[^a-z0-9-]+', '-', '-'.join(partes).lower()) + '.html'

destino_panel = RAIZ / 'panel'
shutil.rmtree(destino_panel, ignore_errors=True)
destino_panel.mkdir()
cola, vistas = [clave('index.php')], set()
while cola:
    c = cola.pop(0)
    if c in vistas:
        continue
    assert len(vistas) < 200, 'Demasiadas páginas'
    vistas.add(c)
    p = leer('panel/' + c[0] + ('?' + urllib.parse.urlencode(c[1]) if c[1] else ''))
    assert 'name="respaldo"' not in p, 'La sesión no se abrió'
    p = p.replace(f'manifest.php?llave={llave}', 'manifest.webmanifest').replace(f'entrar.php?llave={llave}', 'avisos.html')

    def enlace(m):
        destino = html.unescape(m[1])
        if destino.startswith(('#', 'tel:', '../', 'manifest.')) or 'instagram.com' in destino:
            return m[0]
        if 'foto.php' in destino:
            return f'href="{FOTO_REFERENCIA}"'
        nueva = clave(destino) if not destino.startswith('http') else None
        if nueva is None:
            return 'href="#" data-sin-muestra'
        cola.append(nueva)
        ancla = urllib.parse.urlsplit(destino).fragment
        return f'href="{archivo(nueva)}{"#" + ancla if ancla else ""}"'

    p = re.sub(rf'<input type="hidden" name="{csrf[1]}"[^>]*>', '', p)
    p = re.sub(r'href="([^"]*)"', enlace, p)
    p = re.sub(r'src="foto\.php[^"]*"', f'src="{FOTO_REFERENCIA}"', p)
    p = re.sub(r'\.\./(assets|fotos)/', r'../web/\1/', p)
    p = p.replace('<html lang="es">', '<html lang="es" data-panel>')
    p = p.replace('</title>', f'</title>\n<script src="../muestra/muestra.js?v={version}"></script>', 1)
    assert csrf[2] not in p and 'csrf' not in p and llave not in p, c
    (destino_panel / archivo(c)).write_text(p)
# La muestra también se instala en el teléfono, con avisos de ejemplo.
manifiesto = json.loads((RAIZ / 'web/panel/manifest.webmanifest').read_text())
manifiesto |= {'start_url': './index.html', 'name': 'Agenda Mariana Sketch (muestra)'}
for icono in manifiesto['icons']:
    icono['src'] = icono['src'].replace('../assets', '../web/assets')
(destino_panel / 'manifest.webmanifest').write_text(json.dumps(manifiesto, ensure_ascii=False, indent=2))
(destino_panel / 'sw.js').write_text((RAIZ / 'web/panel/sw.js').read_text().replace('../assets', '../web/assets').replace('index.php', 'index.html'))
(RAIZ / '.nojekyll').touch()
print(len(vistas), 'páginas del panel;', len(dias), 'meses con horarios')
