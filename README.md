# HydroBox Web/API

Aplicación Laravel de HydroBox para operación web, visualización y gestión. El
repositorio conserva todavía el esquema y el código de rollback Web/Mobile
legacy, deshabilitado por defecto. La
API central `/api/v1` ya expone autenticación humana, perfil, catálogos, ciclos,
telemetría, commands, intenciones de dosis y Automation. Web y Mobile ya usan
el dominio versionado; deployment e integración operacional siguen pendientes.

## Stack verificado

- PHP `^8.2` y Laravel `^12`.
- Blade, Tailwind CSS, Alpine y Vite.
- Pest/PHPUnit para pruebas con SQLite en memoria.
- Composer y npm con locks versionados.

El baseline de seguridad de 2026-09-25 se verificó con PHP 8.3, Composer y
Node/npm a partir de locks sin advisories conocidos. `package.json` acepta Node
`>=22.12.0` o `^20.19.0`.

## Preparación local

1. Copiar `.env.example` a `.env`.
2. Generar una clave local con `php artisan key:generate`.
3. Sustituir cada marcador `<secret>` con una credencial local; nunca
   versionarla.
4. Instalar los locks con `composer install` y `npm ci`.

El `.env.example` es exclusivamente DEV. En producción el bootstrap exige
HTTPS, `APP_DEBUG=false`, `APP_KEY`, cookies secure/HttpOnly/cifradas con
SameSite `lax|strict`, source Core, CA para DB remota y mTLS completo si MQTT v1
está habilitado. Las superficies `/api/*` legacy y `chatify/api/*` también
permanecen deshabilitadas salvo rollback explícito. Consultar
[HD-017 security hardening](docs/HD_017_SECURITY_HARDENING.md).

No ejecutar `php artisan migrate` sobre una base compartida o desconocida. Las
migraciones Laravel describen el esquema Web legacy y sus tablas propias de
API; dos endpoints legacy aún dependen de procedimientos almacenados que no
están versionados en este repo.

La API usa dos conexiones separadas:

- `DB_*`: datos propios de Laravel/Web, incluidos memberships y principales
  Edge;
- `HYDROBOX_CORE_DB_*`: esquema canónico Core v7 (`hydrobox`). Sus tablas de
  dominio se instalan desde `../Desktop/database/`; Laravel no duplica ese DDL.

Core v7 aún no tiene una dimensión multi-sitio de dominio. Por seguridad,
`HYDROBOX_CORE_SITE_KEY` es obligatorio y liga esa conexión a un solo sitio;
una petición para otro sitio se oculta con 404 y una configuración ausente
falla con 503. El feed catch-up usa además `HYDROBOX_CORE_DEVICE_KEY` para ligar
los intents del sitio a su único Edge autorizado actual; puede heredar
temporalmente `HYDROBOX_MQTT_V1_DEVICE_KEY`, pero se recomienda declararlo de
forma explícita. Multi-tenancy y routing multi-device reales requieren
diseño/esquema posterior.

La transición de pantallas Web usa `HYDROBOX_WEB_DOMAIN_SOURCE=core`. El valor
`legacy` conserva temporalmente el origen anterior como rollback explícito; un
fallo Core nunca cambia de fuente silenciosamente. Nuevas instalaciones deben
usar `core`. Mobile ya consume API v1; no habilitar la API legacy salvo una
ventana temporal y documentada de rollback.

`HYDROBOX_LEGACY_API_ENABLED=false` y
`HYDROBOX_CHATIFY_API_ENABLED=false` son los defaults seguros. El primer opt-in
vuelve a registrar los once endpoints Mobile sin versión; el segundo vuelve a
registrar la API separada de Chatify. Ninguno afecta la API v1 ni la UI Chatify
autenticada en `/chatify`. Tras cambiar un flag, limpiar/recrear el cache de
configuración del entorno antes de verificar `php artisan route:list`.

La migration de idempotencia API se ejecuta deliberadamente sobre la conexión
Core para compartir transacción con cada mutación de dominio. Configurar ambas
conexiones antes de migrar y usar siempre bases aisladas en DEV/TEST.

## Verificación reproducible

Desde PowerShell:

```powershell
.\scripts\verify-web.ps1
```

Si PHP, Composer o npm no están en `PATH`, indicar sus ejecutables:

```powershell
.\scripts\verify-web.ps1 `
  -PhpPath 'C:\ruta\a\php.exe' `
  -ComposerPath 'C:\ruta\a\composer.phar' `
  -NpmPath 'C:\ruta\a\npm.cmd'
```

El script valida manifests/plataforma, instala exactamente los locks, revisa
sintaxis PHP, ejecuta Pest sobre SQLite en memoria y compila los assets. Para
una repetición rápida con dependencias presentes, usar `-SkipInstall`.

Para la verificación adicional de Smart Rules sobre MariaDB10.6/Core v7 real,
con Docker y el checkout hermano Desktop disponible:

```powershell
.\scripts\verify-smart-rule-core.ps1 -PhpPath 'C:\ruta\a\php.exe'
```

El helper monta la DB efímera en RAM, verifica su guard de aislamiento antes de
mutar y retira solo su contenedor. No migra ni prueba contra la DB persistente.
La suite normal cubre los endpoints HTTP; esta comprobación adicional cubre
precisión, CHECK y concurrencia real. Ver [contrato humano](docs/API_V1_DESIGN.md#smart-rules-humanas--extensión-aceptada-2026-10-21).

Consulta [docs/WEB_BASELINE.md](docs/WEB_BASELINE.md) para el inventario,
límites conocidos y la transición planificada. La continuidad global del
proyecto está en `../Desktop/docs/project/`.

## API central v1

WB-002 definió una superficie aditiva `/api/v1`; la implementación conserva el
código legacy para rollback, pero no registra esas rutas por defecto. Consultar:

- [diseño funcional](docs/API_V1_DESIGN.md);
- [modelo de seguridad](docs/API_SECURITY.md);
- [OpenAPI 3.1](docs/api/openapi.json);
- [ejemplos contractuales](docs/api/examples/).

El diseño WB-002 fue **ACCEPTED** el 2026-09-06. `WB-003` implementa once rutas:

- cinco catálogos canónicos por keys lógicas;
- listado, creación idempotente, detalle y actualización de ciclos;
- listado paginado e ingesta idempotente de telemetría.

La frontera humana v1 implementa además:

- `POST /api/v1/auth/token`: access opaco de 15 minutos y refresh de 30 días;
- `POST /api/v1/auth/refresh`: rotación de ambos tokens y detección de reuse;
- `POST /api/v1/auth/logout`: revocación de la familia actual;
- `GET /api/v1/me`: principal, rol, sitios y scopes canónicos.

Los tokens se persisten únicamente como hashes. Cambiar password o rol,
suspender o eliminar la cuenta revoca todas sus familias. La migration añade el
UUID API de usuarios y el store de refresh; debe ejecutarse por el proceso de
despliegue del entorno, nunca contra una base desconocida. Esta implementación
no crea credenciales reales ni autoriza deployment.

Las rutas v1 usan Sanctum, scopes, membresía por sitio, roles humanos y un
principal Edge separado ligado a sitio/dispositivo. HD-012 ya implementa el
contrato y `POST /api/v1/sites/{site_key}/sync/events`: persiste receipts
parciales, deduplica y proyecta cada evento atómicamente sobre Core v7. El
bootstrap/rotación de credenciales Edge sigue pendiente para la fase de
seguridad del servidor.

HD-019 añade `GET /api/v1/sites/{site_key}/sync/smart-rules`: entrega únicamente
reglas habilitadas de Core v7 a la identidad Edge ligada, con scope
`sync:read`, páginas acotadas, cursor firmado, revisión SHA-256 y ETag fuerte.
Leer el snapshot no ejecuta comandos ni cambia estado físico.

`WB-004` agrega doce operaciones para commands, dosing y Automation. Commands
se persisten `pending`; dosing guarda una intención propia en ml y nunca
calcula duración en Web; Automation usa `If-Match`/ETag fuerte. El transporte
MQTT, la calibración Edge y los ACK físicos continúan pendientes y no se
simulan como éxito.

La implementación incremental continúa en el
[Epic Web #1](https://github.com/Luisgabrielmancillas/HydroBoxWeb/issues/1).
Core v7 se consume mediante una conexión `hydrobox_core`; sus tablas siguen
siendo propiedad de los scripts SQL del repo Desktop y no se duplican como
migrations Laravel.

El alcance, verificación y límites actuales de WB-003 están en
[docs/WB_003_IMPLEMENTATION.md](docs/WB_003_IMPLEMENTATION.md).

La decisión y el cierre técnico de WB-004 están en
[docs/WB_004_IMPLEMENTATION.md](docs/WB_004_IMPLEMENTATION.md); la auditoría
previa permanece en [docs/WB_004_AUDIT.md](docs/WB_004_AUDIT.md).

El diseño de infraestructura WB-005 está en
[docs/WB_005_INFRASTRUCTURE_DESIGN.md](docs/WB_005_INFRASTRUCTURE_DESIGN.md),
con el runbook en
[docs/runbooks/UNIVERSITY_SERVER_OPERATIONS.md](docs/runbooks/UNIVERSITY_SERVER_OPERATIONS.md).
No representa un deployment ni contiene datos reales del servidor.

La auditoría y el diseño incremental WB-006 están en
[docs/WB_006_LEGACY_AUDIT.md](docs/WB_006_LEGACY_AUDIT.md) y
[docs/WB_006_TRANSITION_DESIGN.md](docs/WB_006_TRANSITION_DESIGN.md); el
[manifiesto de retiro](docs/WB_006_RETIREMENT_MANIFEST.md) separa rollback,
contratos Mobile y candidatos sin ruta. Landing,
Dashboard, Comparación, Notificaciones, Historial/PDF y Gestión de hortalizas ya
usan Core mediante ports internos. Historial conserva filtros, paginación, UTC y
la diferencia entre cero y dato ausente. El cambio Web de cultivo usa una key
lógica, exige rol administrador y cierra/inicia el ciclo activo atómicamente;
repetir la selección actual no crea otro ciclo. Mobile ya está migrado; la
eliminación definitiva del código legacy continúa pendiente de demostrar cero
consumidores externos.

SCADA también usa Core: sensores, actuadores y nutrientes se identifican por keys
lógicas, y la interfaz separa estado deseado, reportado y disponibilidad. Bajo
`HYDROBOX_WEB_DOMAIN_SOURCE=core`, cada toggle registra un command idempotente y
cada dosis registra una intención durable en ml; ambas permanecen `pending`
hasta que Edge aporte transporte, calibración y evidencia física. Web no publica
MQTT ni presenta la aceptación como ACK. El rollback explícito `legacy` conserva
temporalmente los IDs numéricos y el control MQTT anterior.

## Transporte MQTT v1

WB-007 ya dispone de [auditoría](docs/WB_007_MQTT_AUDIT.md) y
[diseño aceptado](docs/WB_007_MQTT_DESIGN.md). El contrato define
topics versionados backend→Edge, QoS 1 no-retained, TLS con identidad/ACL por
dispositivo, outbox Core transaccional, expiry, dedupe y trazabilidad. Los
receipts y hechos Edge→servidor permanecen en el sync HTTPS de HD-012 para no
confundir PUBACK con persistencia o ACK físico.

Los schemas y golden fixtures viven en `docs/mqtt/v1/`. La
[implementación](docs/WB_007_IMPLEMENTATION.md) añade outbox Core transaccional,
worker con lease/retry/expiry y un publisher MQTT 3.1.1 que exige mTLS, verifica
peer/hostname y espera PUBACK antes de devolver éxito. El modo
`HYDROBOX_MQTT_V1_ENABLED=false` es el default; habilitarlo exige identidad,
destino y rutas absolutas de certificados explícitos.

El subscriber Edge Paho y el harness cross-repo ya validan localmente
Web→broker efímero→Edge→SQLite con PKI desechable, ACL por identidad,
QoS 1/no-retained, PUBACK, ACK manual durable y dedupe. El broker institucional,
PKI real y deployment siguen pendientes/gated. No activar el transporte fuera
del harness sin esa infraestructura. MQTT legacy continúa aislado y nunca es
fallback automático del flujo Core.

El worker operacional se ejecuta como singleton mediante:

```powershell
php artisan hydrobox:mqtt-v1-work --isolated
```

`--once` procesa un solo lote. Ningún comando se inicia automáticamente y el
modo deshabilitado no abre red.

El probe `scripts/mqtt-v1-publish-fixture.php` es exclusivo del harness
coordinado por `../Desktop/scripts/verify-mqtt-v1-transport.ps1`; no es un
entrypoint productivo y solo consume golden fixtures versionados.

## Sync HTTPS v1

El endpoint Edge `POST /api/v1/sites/{site_key}/sync/events` exige Sanctum,
scope `sync:write`, sitio/dispositivo coincidentes e `Idempotency-Key` igual al
`batch_uuid`. Core v7 conserva batch, eventos aceptados y receipts terminales;
un retry idéntico devuelve `duplicate` sin reproyectar. Validación o conflicto
permanente produce un receipt `rejected` por evento, mientras un fallo de
infraestructura revierte el batch completo.

Las proyecciones cubren telemetría, lifecycle de commands, reported state,
recepción de dosing, aplicaciones físicas y health. Solo lecturas `ok` producen
valores; cero se conserva y missing/error se omiten. `nutrient.applied` enlaza
la intención con el `command_uuid` calibrado por Edge y no fabrica una fila
`actuator_commands`. Ver
[implementación HD-012](docs/HD_012_SYNC_INGEST_IMPLEMENTATION.md).

El feed `GET /api/v1/sites/{site_key}/sync/commands` entrega commands y dosing
vigentes al Edge configurado sin mutar su lifecycle. El harness coordinado por
`../Desktop/scripts/verify-sync-v1-cross-repo.ps1` ejecuta Laravel real con
SQLite temporal y el adapter HTTPS Edge por un bridge local sin listener. Cubre
response perdida, retry/restart, duplicate, conflicto, receipts mixtos y cursor
durable; no usa red externa ni representa un deployment institucional.
