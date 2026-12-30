"""Arma dist/mariana-hostinger.zip con lo que va en public_html. Uso: python3 herramientas/empaquetar.py"""
import re
import secrets
import zipfile
from pathlib import Path

RAIZ = Path(__file__).resolve().parent.parent
WEB, DIST = RAIZ / 'web', RAIZ / 'dist'
DIST.mkdir(exist_ok=True)

# La clave evita que otra persona instale el sitio antes. Se conserva entre paquetes.
archivo_clave = DIST / 'CLAVE DE INSTALACION.txt'
if not archivo_clave.exists():
    archivo_clave.write_text('-'.join(secrets.token_hex(2) for _ in range(6)) + '\n')
    archivo_clave.chmod(0o600)
clave = archivo_clave.read_text().strip()
assert re.fullmatch(r'[0-9a-f-]{20,}', clave)

config = f"""<?php
declare(strict_types=1);

return [
    'db' => ['host' => 'localhost', 'nombre' => '', 'usuario' => '', 'clave' => ''],
    'clave_instalacion' => '{clave}',
    'secreto' => '{secrets.token_hex(32)}',
];
"""
destino = DIST / 'mariana-hostinger.zip'
with zipfile.ZipFile(destino, 'w', zipfile.ZIP_DEFLATED) as z:
    for ruta in sorted(WEB.rglob('*')):
        rel = ruta.relative_to(WEB).as_posix()
        privado = rel in ('config.php', 'config.example.php') or (rel.startswith('storage/fotos/') and ruta.name != '.htaccess')
        if ruta.is_file() and ruta.name != '.DS_Store' and not privado:
            z.write(ruta, rel)
    z.writestr('config.php', config)
destino.chmod(0o600)
print(destino.relative_to(RAIZ), f'{destino.stat().st_size / 1e6:.1f} MB')
