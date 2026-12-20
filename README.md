# Registro por líderes

Plataforma web para registrar personas mediante un enlace (o código QR) único por líder.
Todos los registros quedan en una sola base de datos MySQL, relacionados con su líder, y un
panel muestra el total general y el desglose por líder.

**Stack:** PHP 8.1+ (sin frameworks ni Composer) · MySQL/MariaDB · HTML/CSS/JS sin dependencias de build ·
Chart.js y qrcode-generator incluidos localmente en `public/assets/vendor`.
Se eligió así porque corre tal cual en hosting compartido (GoDaddy cPanel), sin pasos de compilación.

## Formulario de registro

| Campo | Regla |
|---|---|
| Nombre completo | Obligatorio, solo letras/espacios/`'.-`, 3–120 caracteres |
| Cédula | Obligatoria y única, 6–10 números (se aceptan puntos al escribir y se eliminan) |
| Teléfono celular | Obligatorio, 10 dígitos que empiezan por 3 (se quita `+57` si lo escriben) |
| Dirección | Obligatoria, 5–150 caracteres |
| Comuna o corregimiento | Obligatorio; lista de las 22 comunas y 15 corregimientos (tabla `ubicaciones`) |
| Correo | Opcional, formato válido |
| Autorización de datos | Casilla obligatoria. Texto **borrador** en `app/views/partials/autorizacion-datos.php`: completa los `[CAMPOS]` y hazlo revisar antes de publicar |

## Eventos, cupo e ingreso con QR

- **Eventos:** se crean en `/admin` y solo uno está **activo**. El registro y el ingreso usan siempre el evento activo.
- **Cupo:** cada líder tiene un cupo por evento (5 por defecto), editable en `/admin` → botón **Cupo**.
- **QR de la persona:** al registrarse recibe un QR personal (token aleatorio asociado a su cédula) que vale para todos sus eventos.
  Lo puede recuperar en `/mi-qr` con cédula + celular, y el admin lo descarga desde **Personas**.
- **Validadores:** al escanear un QR, el celular pide el **PIN de validador** solo la primera vez (`validador_pin_hash` en config).
  Luego muestra la ficha y el botón **Registrar ingreso** (una sola vez por evento). Desde `/admin` se desautorizan todos los celulares.
- **Panel del líder:** `/lider/{token_panel}` muestra "ingresados X de N" del evento activo. El enlace sale en la columna **Mi panel** del Excel.
- Una cédula ya registrada solo puede inscribirse a otro evento con el **mismo celular** (nadie usa datos ajenos conociendo solo la cédula).
- **Desactivar personas (por evento):** desde `/admin` → **Personas** o desde el panel del líder. Libera el cupo, deja de contar en el
  dashboard y su QR muestra "Inscripción desactivada". No se puede desactivar a quien ya ingresó; reactivar exige cupo disponible.
- Base desplegada con la versión anterior: ejecutar **una vez** `database/migracion_002_eventos_ingresos.sql` y luego
  `database/migracion_003_desactivar_inscripciones.sql` (con respaldo previo).
- **Eliminar líderes:** botón **Eliminar** en la tabla de líderes. Solo procede si el líder no tiene personas inscritas en ningún
  evento; si tiene, se pide usar **Desactivar** para no perder registros ni ingresos.

## Formulario general y boletos por líder

- **Formulario general:** `/registro` (público). Mismos campos que el enlace del líder más una lista desplegable de
  **líderes con buscador**. Solo aparecen líderes activos con cupo disponible en el evento activo (usa el cupo de cada
  líder); al llenarse, el líder sale de la lista. Al registrarse muestra el QR igual que el enlace del líder.
- **Boletos por líder:** `/boletos/{boletos_token}` (público, sin login). Inscritos activos del evento activo agrupados
  por líder, con buscador por líder o nombre. Botón **Descargar boleto** (PNG con evento, fecha, QR, nombre, cédula con
  los últimos 4 dígitos y líder) y **Descargar los N boletos (ZIP)** por líder.
  Requiere `boletos_token` en `config/config.php` (`php -r "echo bin2hex(random_bytes(16)), PHP_EOL;"`). Quien tenga el
  enlace puede descargar todos los boletos: compártelo solo con quien los envía; para invalidarlo, cambia el token.
- **Compartir por WhatsApp:** al registrarse (y en la página de boletos) el botón usa la función de compartir del
  celular y envía el boleto como foto; donde no existe (computador) lo descarga. **Registrar otra persona** limpia el
  formulario sin recargar.
- Los dos enlaces aparecen en `/admin` → **Formulario general y boletos**, con botón para copiarlos.

## Personal de ingreso, menú y cierre de registro

- **PIN de ingreso (registrar entradas):** para escanear o registrar un ingreso el celular pide el **PIN compartido**
  (`validador_pin_hash` en config) una sola vez, hasta tocar **Salir**.
- **Usuario del personal de ingreso (menú):** `/ingreso`. Cada persona entra con **usuario y contraseña** creados en
  `/admin` → **Personal de ingreso** (requiere `database/migracion_005_usuarios_ingreso.sql`) y ve el menú con los demás
  módulos. Si tiene sesión al registrar, el ingreso queda a su nombre; si no, como "PIN". Desactivar un usuario o
  cambiarle la contraseña cierra sus sesiones.
- **Lector de QR:** `/ingreso/escanear` abre la cámara en la página (librería jsQR, Apache 2.0, en
  `public/assets/vendor`). Lee el boleto, muestra la ficha, **Registrar ingreso** y vuelve solo a la cámara. Las pantallas
  de escaneo no muestran el menú. Escanear con la app de cámara del celular (`/i/...`) sigue funcionando.
- **Reporte Excel:** `/admin` → Líderes → **Reporte de inscritos por líder (Excel)**: hoja de resumen por líder y hoja con
  todas las personas de cada líder (datos, estado, fecha de registro, hora de ingreso y quién lo registró). Usa el evento
  elegido en el selector de la gráfica.
- **Menú:** el administrador y el personal de ingreso ven arriba un menú (Administración solo para el admin, Ingreso,
  Formulario general, Boletos, Recuperar QR, Salir). Todo abre en la misma pestaña. Los asistentes no ven el menú.
- **Cerrar registro:** en `/admin` → **Eventos**, columna **Registro**, botón **Cerrar/Abrir registro**. Cierra el
  formulario general y los enlaces de los líderes de ese evento. Requiere `database/migracion_004_cerrar_registro.sql`.

## Estructura

```
registro-lideres/
├── public/                  ← ÚNICA carpeta expuesta a la web (document root)
│   ├── index.php            front controller + tabla de rutas
│   ├── .htaccess            reescritura a index.php
│   └── assets/              css, js (registro.js, admin.js) y vendor (Chart.js, QR)
├── app/                     backend (no accesible desde la web)
│   ├── bootstrap.php        carga de config, manejo de errores, cabeceras de seguridad
│   ├── Database.php         PDO + todas las consultas (parametrizadas)
│   ├── Validator.php        validación del lado del servidor
│   ├── Auth.php             sesión de administración + CSRF
│   ├── Http.php             respuestas JSON, escape HTML, vistas
│   ├── controllers/         PublicController.php, AdminController.php
│   └── views/               registro, admin, login, enlace-invalido
├── config/
│   ├── config.example.php   plantilla (se sube a GitHub)
│   └── config.php           credenciales reales (NO se sube: .gitignore)
└── database/schema.sql      esquema MySQL
```

## Rutas

| Método | Ruta | Descripción |
|---|---|---|
| GET  | `/r/{token}` | Formulario de registro del líder |
| POST | `/api/registro/{token}` | Guarda la persona (JSON) |
| GET  | `/registro` · POST `/api/registro` | Formulario general (la persona elige su líder) |
| GET  | `/boletos/{boletos_token}` · GET `/api/boletos/{boletos_token}` | Boletos agrupados por líder (público con token) |
| GET/POST | `/admin` | Ingreso y panel de administración |
| POST | `/admin/salir` | Cerrar sesión |
| GET  | `/api/admin/lideres` | Lista de líderes con enlace y total |
| POST | `/api/admin/lideres` | Crear líder `{nombre}` |
| POST | `/api/admin/lideres/{id}` | Editar `{nombre?, activo?}` |
| POST | `/api/admin/lideres/{id}/regenerar` | Nuevo token (invalida enlace y QR anteriores) |
| POST | `/api/admin/lideres/{id}/eliminar` | Elimina el líder solo si no tiene personas inscritas (si tiene, responde 409) |
| GET  | `/api/admin/estadisticas?evento=` | Datos de la gráfica (inscritos vs ingresados) |
| GET  | `/qr/{token}` | Descarga del QR de registro del líder |
| GET  | `/mi-qr` · POST `/api/mi-qr` | Recuperar el QR de ingreso (cédula + celular) |
| GET/POST | `/i/{token_qr}` | Validación de ingreso (PIN la primera vez, luego registrar ingreso) |
| GET  | `/lider/{token_panel}` | Panel privado del líder |
| GET/POST | `/api/admin/eventos`, POST `/api/admin/eventos/{id}/activar` | Eventos |
| GET  | `/api/admin/lideres/{id}/personas` | Personas del líder en un evento |
| GET  | `/api/admin/validadores` · POST `/api/admin/validadores/revocar` | Celulares de validadores |

## Ejecutar en local

```bash
# 1. Base de datos
mysql -u root -p -e "CREATE DATABASE registro_lideres CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
mysql -u root -p registro_lideres < database/schema.sql

# 2. Configuración
cp config/config.example.php config/config.php
php -r "echo password_hash('TuClaveSegura', PASSWORD_DEFAULT), PHP_EOL;"   # pega el hash en config.php
# edita config.php: base_url = http://localhost:8000 y los datos de la BD

# 3. Servidor
php -S localhost:8000 -t public public/index.php
```

Abre `http://localhost:8000/admin`, crea un líder y usa su enlace o QR.

## Despliegue en GoDaddy (cPanel)

1. **Base de datos:** cPanel → *Bases de datos MySQL*: crea la BD y el usuario, asígnale todos los
   privilegios. En *phpMyAdmin* selecciona la BD → *Importar* → `database/schema.sql`.
2. **Código:** cPanel → *Git™ Version Control* → *Create* → pega la URL del repositorio de GitHub y
   clónalo en una ruta **fuera** de `public_html`, por ejemplo `/home/USUARIO/registro-lideres`.
   (Repositorio privado: agrega una *deploy key* SSH de cPanel en GitHub.)
3. **Dominio:** cPanel → *Dominios* → crea un subdominio (p. ej. `registro.tudominio.com`) con
   raíz de documentos `/home/USUARIO/registro-lideres/public`.
   Así `app/` y `config/` nunca quedan expuestos.
4. **Configuración:** en el *Administrador de archivos*, copia `config/config.example.php` como
   `config/config.php` y completa: `base_url` (`https://registro.tudominio.com`), datos de la BD
   (en GoDaddy el host suele ser `localhost`) y `admin_password_hash`. Deja `debug` en `false`.
5. **PHP:** cPanel → *Select PHP Version*: 8.1 o superior con `pdo_mysql` y `mbstring` activos.
6. **SSL:** activa HTTPS (AutoSSL) para el subdominio; la cookie de sesión se marca `Secure` sobre HTTPS.
7. **Actualizar:** tras cada `git push`, en *Git Version Control* → *Manage* → *Pull or Deploy* → *Update from Remote*.

> Si debes usar el dominio principal (`public_html`) en vez de un subdominio, el `.htaccess` de la
> raíz del proyecto bloquea `app/`, `config/` y `database/` y redirige a `public/`; aun así se
> recomienda la opción del subdominio.

## Seguridad aplicada

- Tokens de 128 bits (`random_bytes`), nunca IDs secuenciales; el líder se resuelve en el servidor desde el token.
- Consultas preparadas con PDO (`ATTR_EMULATE_PREPARES = false`) en todas las operaciones.
- Escape de salida (`htmlspecialchars`) en vistas PHP y `textContent` en JS; CSP sin scripts inline.
- Validación en cliente y servidor; documento único para evitar duplicados.
- Panel protegido con una contraseña (hash bcrypt), sesión `HttpOnly`/`SameSite=Strict` y token CSRF.
- Los errores se registran en el log del servidor y el usuario solo ve un mensaje genérico.
- `config.php` fuera del control de versiones.
