# Mariana Sketch: sitio y agenda

Tatuadora fineline (@mariana.sketch). Trabaja viajando: México, Estados Unidos y Francia. Sus fechas de 2027 se cargan con `php herramientas/fechas_2027.php`.
Objetivo: darle identidad propia y que el cliente solo pueda agendar cuando y donde ella va a estar.

## Decisiones
- PHP 8.1+ sin framework ni build, MySQL/MariaDB por PDO. Corre en cualquier plan de Hostinger. Todo lo publicable vive en `web/`.
- Sin CDNs en producción: fuentes y scripts locales. JS vanilla.
- Enfoques descartados: WordPress + plugin (identidad limitada, mantenimiento); Node/Next (no corre en todos los planes de Hostinger).
- Sin pagos, sin correos automáticos, sin anticipos: fuera de esta versión.

## Reglas de negocio
- **Sede** (`sedes`): lugar donde trabaja. nombre, ciudad, país, dirección (opcional), zona horaria IANA, activa.
- **Estancia** (`estancias`): sede + fecha_inicio + fecha_fin + dias_semana + horarios. Significa "del X al Y estoy en esta sede, trabajo estos días y abro estas horas". Las estancias NO se pueden traslapar en fechas (es una sola persona).
- **Bloqueo** (`bloqueos`): fecha en la que no trabaja aunque haya estancia.
- **Cita** (`citas`): pertenece a una estancia/sede, fecha, hora. Estados: `pendiente`, `confirmada`, `realizada`, `cancelada`.
- Una hora está disponible si: hay estancia de esa sede que cubre la fecha, el día de la semana está en dias_semana, la hora está en horarios, no hay bloqueo, no hay cita no cancelada en esa fecha y hora, y es al menos 24 h en el futuro en la zona horaria de la sede.
- Solicitar cita la crea como `pendiente` y ya aparta la hora. Cancelar la libera.
- Doble reserva imposible a nivel base de datos: columna `turno_activo` VARCHAR(16) NULL UNIQUE = "YYYY-MM-DD HH:MM" mientras no esté cancelada, NULL si cancelada. Capturar el duplicado y responder 409.
- "Dónde está hoy" se calcula: la estancia que cubre hoy (en la zona horaria de su sede).
- Cambiar o borrar una estancia nunca borra citas: si quedarían citas activas fuera, se rechaza con un mensaje que dice cuántas son.

## Esquema (InnoDB, utf8mb4)
- usuarios(id, usuario UNIQUE, clave_hash, creado_en)
- sedes(id, nombre, ciudad, pais, direccion, zona_horaria, activa TINYINT, creado_en)
- estancias(id, sede_id FK, fecha_inicio DATE, fecha_fin DATE, dias_semana VARCHAR(20) ej "1,2,3,4,5" ISO 1=lunes, horarios VARCHAR(255) ej "11:00,14:00,17:00", creado_en)
- bloqueos(id, fecha DATE UNIQUE, motivo)
- citas(id, folio CHAR(8) UNIQUE, sede_id FK, estancia_id FK NULL ON DELETE SET NULL, fecha DATE, hora CHAR(5), estado, turno_activo UNIQUE NULL, nombre, telefono, instagram, idea TEXT, zona_cuerpo, tamano, idioma, notas TEXT, creado_en, actualizado_en)
- cita_fotos(id, cita_id FK CASCADE, archivo, creado_en)
- intentos(id, tipo, ip_hash, creado_en) para limitar login y reservas

## API pública (JSON). Contrato entre landing y backend
`GET api/sedes.php` ->
{"hoy": null | {"sede_id":1,"ciudad":"Chihuahua","pais":"México","hasta":"2027-01-31"},
 "sedes":[{"id":1,"nombre":"...","ciudad":"Chihuahua","pais":"México","direccion":"",
   "estancias":[{"id":3,"inicio":"2027-01-04","fin":"2027-01-31"}]}]}
Solo sedes activas; solo estancias con fin >= hoy, ordenadas. Una sede sin estancias aparece con lista vacía.

`GET api/disponibilidad.php?sede=1&mes=2027-01` -> {"mes":"2027-01","dias":{"2027-01-05":["11:00","14:00"]}}
Solo días con al menos una hora libre. Parámetros inválidos -> 400 {"error":"parametros"}.

`POST api/citas.php` multipart: sede_id, fecha, hora, nombre, telefono, instagram, idea, zona_cuerpo, tamano (chico|mediano|grande), idioma (es|en|fr), mayor_edad=1, sitio (honeypot, vacío), fotos[] (0 a 3, JPG/PNG/WebP, 8 MB c/u)
-> 201 {"folio":"ABCD2345","ciudad":"...","fecha":"...","hora":"..."}
-> 422 {"error":"validacion","campos":{"nombre":"requerido"}} códigos: requerido, invalido, muy_largo, demasiadas, formato, peso
-> 409 {"error":"ocupado"}  -> 429 {"error":"limite"}  -> 500 {"error":"servidor"}
Obligatorios: nombre, telefono (7 a 15 dígitos, conserva +), idea, mayor_edad.

## Identidad
Concepto: **el calco**. Antes de la aguja, el dibujo se transfiere a la piel con papel hectográfico. Azul = sketch, negro = tinta. Mariana pidió azul (el de la tela de su foto de la gorra) con blanco, negro o gris.
Colores: papel #F3F4F5, blanco #FFFFFF, tinta #15171A, grafito #5F646C, calco #1145A8, calco pálido #DFE7F5. Azul plano, nunca degradado.
Tipos: Antonio Thin (100) gigante para el nombre y los títulos, como línea de aguja; Hanken Grotesk para texto e interfaz; Reenie Beanie solo para la palabra "sketch" y como máximo un par de anotaciones a mano.
Mayúsculas y minúsculas normales. Nada de: rótulos en mayúsculas sobre títulos, numeritos 01/02/03, flechas en botones, tarjetas redondeadas con sombra gris, degradados, texto unido con puntos medios, raya larga.
Momento memorable: la **lupa** sobre la hoja de flash. La hoja se ve en violeta (calco); dentro de la lupa se ve en negro (tinta) y ampliada.

# Versión 2 (manda sobre lo anterior si se contradicen)

Principio: el cliente **solicita**, Mariana **acepta**. La solicitud aparta el turno, pero no confirma nada hasta que ella revisa idea y da precio por WhatsApp (promesa: máximo 72 horas).

## Datos nuevos
- citas.tipo: `propia` | `flash` | `coverup` (obligatorio). citas.diseno: VARCHAR(60) NULL, clave de web/contenido/disenos.php; solo con tipo flash y opcional.
- citas.tamano: `chico` | `mediano` | `grande` | `nose` (obligatorio). citas.zona_cuerpo obligatoria.
- citas.duracion: minutos. Al solicitar se estima: chico 120, mediano 180, grande 360, nose 120. Ella la ajusta al aceptar.
- Tipo `coverup`: al menos una foto (error de campo fotos: `requerido`).
- espera(id, sede_id FK, nombre, telefono, idioma, avisado_en NULL, creado_en): gente que quiere saber cuándo hay fechas en esa sede. Mismo teléfono + sede pendiente de avisar no se duplica (responde 201 igual).
- **Traslapes**: dos citas no canceladas no pueden encimarse en tiempo [inicio, inicio+duracion), se revisa en disponibilidad, alta, alta manual, aceptar, reagendar y reactivar. turno_activo UNIQUE se conserva.

## API v2
- `GET api/disponibilidad.php?sede=1&mes=2027-01&tamano=mediano`: tamano opcional (sin él, chico); solo horas donde esa duración cabe sin encimarse con otra cita.
- `POST api/citas.php`: añade tipo, diseno. zona_cuerpo y tamano obligatorios. Lo demás igual.
- `POST api/espera.php`: sede_id, nombre, telefono, idioma, sitio (honeypot) -> 201 {"ok":true}; 422/429/500 con el mismo formato. Límite 5 por hora por IP.

## Página pública, en orden
Portada; Trabajos (tatuajes en piel, filtros Todos/Sillas/Animales/Plantas/Objetos); Diseños (flash, dibujos sueltos: calco azul que se entinta en negro, con "Quiero este"); Dónde estoy; Cómo funciona; Solicitar cita; Preguntas; pie.
Sin lupa.

## Estilo v3 (manda sobre lo anterior)
- Los tatuajes y diseños **no llevan nombre visible** en ningún lado (página, menú, solicitud, panel): solo la imagen. El nombre queda únicamente como texto alternativo para lectores de pantalla.
- Nada rectangular con borde negro: botones en cápsula sin borde, fotos y bloques de esquinas amplias, menú flotante, flechas redondas.
- "Quiero algo parecido" adjunta la foto del tatuaje como referencia de la solicitud.
- El flujo del formulario de 4 pasos está aprobado por el cliente: no cambiarlo.

## Estilo v4: composición editorial y movimiento
- Referencias del cliente: "SkinArt" (foto como lienzo con texto en un recorte, mosaico escalonado, blanco y negro) y "Vibe Ink" (tinta rociada, trazo a mano).
- Portada: lienzo gris con puntillismo (`assets/img/puntos.webp`) y el texto en un recorte de esquinas curvas.
- "Del dibujo a la piel": dibujo `ave-en-espinas`, aguja y tatuaje `t017`, que es el mismo motivo.
- Fotos de trabajo en blanco y negro; toman color al pasar el cursor, al llegar al centro en celular y al abrirse.
- Movimiento: la foto tocada crece hasta el menú (View Transitions), los filtros reacomodan, los pasos del formulario se deslizan, el ave se entinta al bajar. Sin soporte o con movimiento reducido, el cambio es inmediato.
- Panel: primero la próxima cita, luego solicitudes con la referencia en grande; menú con iconos.

## Muestra en GitHub Pages
GitHub Pages no ejecuta PHP. `index.html`, `en.html`, `fr.html`, `panel/` y `muestra/` son una copia navegable con datos inventados. No se editan a mano: se regeneran con `python3 herramientas/exportar_muestra.py` y el servidor local encendido. El sistema real es `web/` y va en Hostinger.

# App del panel y avisos (29 dic 2026)
- El panel es una app instalable (PWA): en iPhone, Safari, Compartir, Agregar a inicio. Requiere iOS 16.4 o más nuevo y HTTPS. Sin App Store.
- `web/app/avisos.php`: Web Push sin librerías (cifrado RFC 8291, firma VAPID). La clave se crea sola y vive en la tabla `ajustes`. `api/citas.php` responde al cliente y después avisa.
- `dispositivos`: sesión guardada 180 días por teléfono (solo la huella de la llave). Cerrar sesión borra el dispositivo y sus avisos (`suscripciones`).
- Ciudades: ella escribe la ciudad; `completar_ciudad` pone país y zona horaria con `web/contenido/ciudades.php`. Si el país tiene varias horas y la ciudad no es conocida, pregunta "¿Qué hora es allá ahora?".
- En la muestra de GitHub Pages el aviso es un ejemplo local: no hay servidor que mande los reales.

# Paquete e instalación (29 dic 2026)
- `python3 herramientas/empaquetar.py` crea `dist/mariana-hostinger.zip` (sin datos ni fotos de clientes) con un `config.php` que ya trae clave de instalación y secreto. `instalar.php` pide los datos de la base, los prueba y los guarda.
- Ensayado con Apache 2.4 + PHP-FPM 8.6 y un usuario de base sin privilegios globales. Pasos: `docs/SUBIR-A-HOSTINGER.md`.
- `dist/pruebas` es una copia instalada para probar a mano, con su propia base (`mariana_pruebas`). Nunca se exporta a la muestra pública.

# Entrada sin contraseña (29 dic 2026)
- Mariana entra con un link personal (`panel/entrar.php?llave=…`). La llave se calcula con `secreto` y `usuarios.clave_hash` (un valor al azar), no se guarda. `manifest.php` la pone en la app instalada, que en iPhone no comparte la sesión de Safari.
- "Cerrar en los demás" cierra los otros dispositivos y cambia el link. Respaldo: la clave de instalación en "Perdí mi link", con límite de intentos.
