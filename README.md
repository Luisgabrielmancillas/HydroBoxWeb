# HydroBox Web / API

Aplicación Laravel: interfaz Web y **API central `/api/v1`** para Android,
Desktop y Edge. Gestiona identidad, datos e intenciones de control;
la operación física pertenece a Edge/Arduino.

Estado de referencia: **10 de noviembre de 2026 · integración #27 abierta**.

## Arquitectura y estado

```text
Navegador ── Web Laravel / Blade
Android ─┐
Desktop ─┼── HTTPS /api/v1 ── Laravel ── MariaDB hydrobox
Edge ────┘                       │
                  outbox MQTT cuando se habilite
                                 ▼
                         Edge Jetson ── Arduino
```

Web usa Core por defecto. Los clientes no acceden directamente a MariaDB ni
publican MQTT. Edge sincroniza hechos y recibe definiciones/órdenes con identidad
propia. No existe una API separada en un cuarto repositorio.

| Superficie | Estado del código |
| --- | --- |
| Web | Landing, resumen/gráficas, comparación, historial/PDF, SCADA, cultivos, alertas y cuentas integrados con Core. |
| API humana | Login/refresh/logout, perfil/cuentas según rol, catálogos, ciclos, telemetría, órdenes, dosis, automatizaciones, reglas y alertas. |
| Sync Edge | Ingesta/recibos idempotentes, feeds de órdenes/reglas/calendarios, registros locales y autoridad original, rechazos y omisiones versionados. |
| MQTT v1 | Outbox y worker implementados con mTLS, deduplicación y expiración; **deshabilitados por defecto**. |
| Cámara local Desktop | Proveedor de permisos API implementado y desplegado en la integración privada, opt-in. Captura/reproducción local en Jetson/Desktop. |
| Cámara remota | Sesiones y clientes WebRTC/WHEP preparados; relay/publicación/TURN y aceptación Web/Mobile reales pendientes. |
| Paridad #27 | Alinear automatizaciones/reglas y el alcance final en Web/Mobile va después de Desktop/offline. |

El servidor inicial dispone de Nginx, PHP/Laravel, MariaDB 11.4/Core 12 y HTTPS
privado por Tailscale. Esto no implica publicación en Internet ni MQTT, hardware
o cámara remota operativos. El estado instalado se controla mediante su plan
de despliegue, no por el HEAD de la rama.

## Stack y locks

| Componente | Versión en el repositorio |
| --- | --- |
| PHP | Manifiesto `^8.2`; **8.3** para pruebas actuales: Pest/PHPUnit lo requieren. |
| Laravel / Sanctum | Locks **12.69.2 / 4.3.3**. |
| Frontend | Blade, Alpine **3.15.0**, Tailwind CSS **4.3.3**, Vite **7.3.7**. |
| Node | `>=22.12.0` o `^20.19.0`; CI usa Node 22. |
| Tests | Pest **4.7.8**, PHPUnit **12.5.33**, SQLite en memoria y MariaDB temporal. |
| Otros | DomPDF, Chatify y `php-mqtt/client`, según `composer.lock`. |

Usar `composer install` y `npm ci`; no regenerar locks para preparar un checkout.
La traducción externa fue retirada; se conservan traducciones internas Laravel.

## MariaDB compartida

Desarrollo local usa **una MariaDB Docker, base `hydrobox`**, compartida con las
herramientas Desktop. La antigua SQLite no participa como fuente operativa ni
como fallback automático.

| Conexión | Tablas y propiedad |
| --- | --- |
| `hydrobox_core` | Core **12**, sin prefijo; DDL/upgrades canónicos en Desktop/database. |
| `hydrobox_web` | Predeterminada del entorno local unificado; reutiliza parámetros Core y añade `web_` a tablas Laravel. |

Son dos conexiones lógicas a la **misma base física**. No equiparar `web_users`
y `users` por ID numérico. Hay excepciones explícitas: `api_idempotency_records`
usa Core sin prefijo para compartir la transacción de dominio. Ver
[LOCAL_SHARED_MARIADB](docs/LOCAL_SHARED_MARIADB.md).

Laravel migra sus tablas, no una copia del DDL Core. Para actualizar una base
existente, identificar versión y aplicar solo los upgrades que correspondan.
No ejecutar `migrate:fresh`, `db:wipe` ni tests destructivos sobre la base
compartida. SQLite en memoria sigue siendo herramienta de tests.

## Desarrollo

Leer [AGENTS.md](AGENTS.md). Con PHP 8.3, Composer, Node y npm:

```bash
composer install
npm ci
```

Para un checkout nuevo, copiar `.env.example` a `.env` y generar **su propia
clave DEV** con `php artisan key:generate`. No sustituir APP_KEY ni configuración
existentes. Coordinar bootstrap Core/Laravel antes de migrar la base compartida.

Referencia sin credenciales:

```dotenv
DB_CONNECTION=hydrobox_web
HYDROBOX_CORE_DB_HOST=127.0.0.1
HYDROBOX_CORE_DB_PORT=3306
HYDROBOX_CORE_DB_DATABASE=hydrobox
HYDROBOX_CORE_DB_USERNAME=<usuario-local>
HYDROBOX_CORE_DB_PASSWORD=<secret>
HYDROBOX_CORE_SITE_KEY=example-site
HYDROBOX_CORE_DEVICE_KEY=example-edge
HYDROBOX_WEB_DOMAIN_SOURCE=core
HYDROBOX_LEGACY_API_ENABLED=false
HYDROBOX_CHATIFY_API_ENABLED=false
HYDROBOX_MQTT_V1_ENABLED=false
HYDROBOX_CAMERA_LOCAL_ENABLED=false
HYDROBOX_CAMERA_V1_ENABLED=false
```

Nombres/defaults en `.env.example`, `config/database.php`, `config/hydrobox.php`
y `config/hydrobox_mqtt_v1.php`. No copiar secretos productivos. El binding
actual liga Core a un sitio/dispositivo; no representa multi-tenancy completo.

Con esquema/configuración preparados, usar `npm run dev` y Herd o
`php artisan serve`. `composer dev` inicia procesos auxiliares; no es un
procedimiento de despliegue ni una autorización para activar controles físicos.

## Contratos

- [OpenAPI](docs/api/openapi.json), [diseño API](docs/API_V1_DESIGN.md) y
  [seguridad](docs/API_SECURITY.md).
- [Operaciones Mobile](docs/api/mobile_v1_operations.json): espejo byte a byte
  con Android.
- [Sync v1](docs/HD_012_SYNC_INGEST_IMPLEMENTATION.md),
  [Sync v2](docs/sync/v2/README.md), [contratos Sync](docs/sync/).
- [MQTT](docs/WB_007_IMPLEMENTATION.md) y [schemas/fixtures](docs/mqtt/v1/).
- [Permisos de cámara local](docs/api/LOCAL_CAMERA_GRANTS.md) y
  [media Web](docs/WB_009_CAMERA_MEDIA_HARDENING.md).

Tokens humanos opacos con refresh rotatorio/revocación de familia; principal
Edge separado. UUID, keys lógicas, UTC, scopes y sitio forman parte del contrato.
Una intención aceptada no prueba ACK físico. Web no convierte ml a duración.
El ACK humano de una alerta tampoco resuelve por sí solo el incidente.

`legacy` es rollback explícito, sin fallback automático ante fallos Core. API
antigua y Chatify API están cerradas por defecto; Chatify Web autenticado es
una superficie distinta. Ver [transición](docs/WB_006_RETIREMENT_MANIFEST.md).

## Verificación

```powershell
.\scripts\verify-web.ps1
```

Acepta rutas de PHP/Composer/npm y `-SkipInstall` con dependencias presentes.
Comprueba plataforma/locks, sintaxis, tests aislados y assets. Los harness
MariaDB están en `scripts/verify-*-core.ps1` y
`scripts/verify-account-lifecycle.ps1`; respetar sus guards de aislamiento.

También: `npm run test:camera`, `npm run test:styles`,
`npm run test:dashboard`, `npm run build`. CI Web y ecosistema Desktop comprueban
superficies distintas; registrar SHA/resultados, sin equiparar simulación con piloto.

## Integración de IA / YOLO

Dataset, entrenamiento y prototipo pueden avanzar en paralelo. **No existen
todavía endpoints, tablas ni resultados de inferencia YOLO en este backend.**
Las Smart Rules actuales son deterministas, no un modelo CNN.

Empezar por la
[guía compartida de IA](https://github.com/Valenciaadev/HydroponicSystem/blob/feature/db-v2/docs/project/AI_INTEGRATION_HANDOFF.md).
El [acuerdo de coordinación](https://github.com/Valenciaadev/HydroponicSystem/blob/feature/db-v2/docs/project/AI_WORKSTREAM_COORDINATION.md)
define los límites con #27, las ramas IA y las propuestas de integración.
Primero acordar entradas, versión del modelo, resultados, permisos y persistencia.
Después Web presentará observaciones autenticadas con fecha, procedencia y estado.
No conectar el modelo directamente a MariaDB/MQTT/actuadores ni reutilizar eventos
Sync con un payload incompatible.

## Repositorios y operación

[Desktop / Edge / Core](https://github.com/Valenciaadev/HydroponicSystem/tree/feature/db-v2)
contiene SQL, contratos físicos y continuidad/aceptación de #27.
[Android](https://github.com/Alexis-Dev3loper/HydroBox/tree/feature-valencia).
Consultar también [infraestructura](docs/WB_005_INFRASTRUCTURE_DESIGN.md) y
[runbook](docs/runbooks/UNIVERSITY_SERVER_OPERATIONS.md).

C02 local se mantiene separado del código publicado de esta rama. Los planes
históricos no prueban qué corre en una VM: revisar el registro operativo antes
de migrar/desplegar/activar workers. No versionar `.env`, certificados privados,
credenciales, imágenes de usuarios ni dumps reales.
