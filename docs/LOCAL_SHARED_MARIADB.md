# Web local sobre la misma MariaDB de Docker — 2026-10-25

## Configuración activa

Por solicitud del usuario, la Web local deja de usar SQLite para sus cuentas.
Laravel y Core utilizan el contenedor existente `hydrobox-mariadb-dev`, puerto
local 3306, base **hydrobox**. No se creó otro servidor ni otra base de datos.

| Conexión Laravel | Tablas | Configuración |
| --- | --- | --- |
| `hydrobox_web` (predeterminada local) | `web_users`, `web_api_site_memberships`, etc. | Misma configuración MariaDB de Core, prefijo `web_` |
| `hydrobox_core` | `users`, `sensors`, `measurements`, `commands`, etc. | Core canónico, sin prefijo |

El prefijo evita colisiones con `users` del Core, que tiene otro esquema y
relaciones existentes. No se equiparan esas identidades por su ID numérico.
Las cuentas API centrales y sus UUID continúan siendo las mismas; Desktop y
Mobile siguen consumiendo la API existente. No se implementó otra autenticación.

La conexión nueva es optativa mediante `DB_CONNECTION=hydrobox_web`; reutiliza
`HYDROBOX_CORE_DB_*`, sin duplicar credenciales. Los ajustes DB genéricos no se
usan para esta conexión. En este workspace se cambió también DB_DATABASE a
hydrobox para evitar conservar una ruta SQLite como referencia de configuración.
APP_KEY y las credenciales se conservaron.

## Traslado efectuado

- Respaldo consistente de MariaDB y SQLite previo a la copia; privado en
  `.artifacts/web-presentation-20261025/`, fuera de los repositorios.
- Mantenimiento breve de Web durante la copia y el cambio; ya retirado.
- Migraciones Laravel existentes aplicadas al nuevo prefijo, sin fresh/reset.
- **Dos cuentas y una membresía de sitio** conservadas, con IDs, UUID, hashes de
  contraseña, roles, estados, perfiles y fechas iguales a los originales.
- Se conservaron las 31 filas del historial de migraciones y sus batches.
- Las 25 tablas de Laravel se cotejaron por su contenido completo; las demás
  tablas de aplicación estaban vacías y también se verificaron.
- `api_idempotency_records` pertenece explícitamente a la conexión Core. Su
  migración creó esa tabla sin prefijo; el origen estaba vacío. No se duplicó
  como tabla de autenticación ni se trasladaron órdenes al Core.
- Conteos de las tablas Core preexistentes sin cambios; versión Core 10.
- SQLite original y sus respaldos se conservaron. No participan en la operación
  normal de Web ni son un fallback automático.

La primera comparación detuvo y revirtió la copia de filas al detectar que la
tabla de idempotencia tenía destino Core explícito. Se inspeccionaron las
tablas nuevas vacías y se completó la copia con esa distinción, sin recrearlas
ni modificar los registros Core existentes.

## Operación y verificación

Mantener Docker y `hydrobox-mariadb-dev` iniciados para usar Web local.
La inspección de runtime confirma `hydrobox_web`/`hydrobox_core`, ambas MariaDB
y misma base. El proveedor de usuarios recupera el administrador migrado y
renderiza Perfil y SCADA reales abriendo únicamente esas dos conexiones.

**No ejecutar `migrate:fresh`, `db:wipe` ni un reset de pruebas sobre hydrobox.**
Las herramientas Laravel de borrado global pueden afectar tablas de Core
aunque la conexión tenga prefijo. Utilizar únicamente migraciones ordinarias
autorizadas y pruebas con sus bases efímeras verificadas.

El ensayo `SharedMariaDbDatabaseTest` usa MariaDB temporal con puerto aleatorio
distinto de 3306 y guard de pertenencia. Comprueba migraciones con prefijo,
referencias a `web_users`, login/logout Web, Perfil, tokens y preservación de
las identidades sin prefijo. Se ejecuta junto al harness de cuentas mediante
`scripts/verify-account-lifecycle.ps1`.

Resultado final: **608 pruebas Laravel / 4929 aserciones** y **13 escenarios
MariaDB / 121 aserciones**, todos correctos. Pint y revisión de diff correctos.
El ensayo incluye lectura de perfil y listado administrativo con permisos y
subconsultas prefijadas. Un ensayo previo del harness concurrente de cuentas
excedió su límite de 15s en Windows; la ejecución final pasó con el mismo límite,
sin modificar las protecciones ni los timeouts de esas pruebas.

Este trabajo no despliega servicios en Debian/Jetson, no activa hardware y no
reanuda el offline de #27. Los cambios permanecen locales hasta autorización
de push; la siguiente actividad es la revisión de interfaces del usuario.
