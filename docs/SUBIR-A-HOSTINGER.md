# Subir la página a Hostinger

Los nombres de los menús pueden cambiar un poco según el plan.

## Antes de empezar
Pídele a tu jefe:
- **Acceso a Hostinger.** Lo da desde Perfil, Cuenta compartida (Account sharing), con tu correo. El rol Colaborador basta.
- **Qué dominio** va a usar la página, y si ya hay otra página en ese dominio.

Ten a la mano, de la carpeta `dist`:
- `mariana-hostinger.zip`
- `CLAVE DE INSTALACION.txt`

## Pasos
1. **Abre el sitio** en Hostinger. Si `public_html` ya tiene una página, detente y pregunta antes de borrar nada.
2. **Revisa PHP.** En la configuración de PHP elige la versión 8.3 (mínimo 8.1).
3. **Activa el candado (SSL/HTTPS)** del dominio. Sin él no funcionan ni la app ni los avisos.
4. **Crea la base de datos.** En Bases de datos agrega una nueva y anota nombre, usuario y contraseña. Hostinger pone un prefijo como `u123456789_`: usa los nombres completos.
5. **Sube el paquete.** En el Administrador de archivos entra a `public_html`, sube `mariana-hostinger.zip` y extráelo ahí mismo. `index.php` debe quedar directamente dentro de `public_html`, no en otra carpeta. Después borra el zip de Hostinger.
6. **Instala.** Abre `https://TU-DOMINIO/instalar.php`, llena los datos de la base y la clave de instalación, que está en el archivo de texto. Al terminar, esa pantalla se cierra sola y entras al admin.
7. **Manda el link personal a Mariana.** En App y avisos toca Mostrar código QR para que lo escanee, o Copiar mi link y mándaselo solo a ella. No usa usuario ni contraseña.
8. **Guarda la clave de instalación.** También es la clave de respaldo, por si algún día se pierden el teléfono y el link.

## Comprobar
- [ ] La página abre con `https://` y muestra las ciudades.
- [ ] En el iPhone: abrir el link personal en Safari, Compartir, Agregar a inicio.
- [ ] Abrir la app (entra directo), ir a App y avisos, Activar avisos. Llega uno de prueba.
- [ ] Pedir una cita desde otro teléfono, con foto. Llega el aviso y la foto se ve en el panel.
- [ ] Cancelar la cita de prueba.
- [ ] Revisar que las copias de seguridad de Hostinger estén activas.
