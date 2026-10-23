# HydroBox API central v1 — diseño funcional

Actualizado: **2026-10-23**

Estado: **ACCEPTED / IMPLEMENTACIÓN INCREMENTAL WB-003–WB-004**. La base
contractual fue aprobada el **2026-09-06**.
El contrato machine-readable está en `docs/api/openapi.json` y es aditivo: las
rutas `/api/*` legacy continúan intactas durante la transición.

## Fuentes contrastadas

- Core v3 y `Desktop/docs/project/CONTRACTS.md`.
- `DEC-005`, `DEC-007`, `DEC-008`, `DEC-012`–`DEC-017`, `DEC-028`–`DEC-035` y
  `DEC-044`–`DEC-045`.
- Runtime/SQLite Edge y auditoría `SYNC_OFFLINE_AUDIT.md`.
- Cliente Android `HydroApi.kt` y characterization tests de WB-001.
- Rutas/controladores/MQTT legacy del Web.

El código real tiene prioridad. El OpenAPI no convierte campos futuros en
tablas existentes ni autoriza migraciones.

## Frontera v1

- Major version en URI: `/api/v1`.
- JSON UTF-8; respuestas de éxito `{data, meta}`.
- Errores `application/problem+json` compatibles con Problem Details y un
  `code` estable de dominio.
- `meta.api_version="1"` y `meta.request_id` UUID en cada respuesta con cuerpo.
- Recursos compartidos usan keys lógicas; ocurrencias usan UUID. IDs numéricos
  de Laravel/Core nunca son identidad externa.
- Timestamps de red se normalizan a RFC 3339 UTC terminado en `Z`, con
  precisión de hasta microsegundos. La presentación local ocurre en clientes.
- Colecciones grandes usan cursor opaco, `limit` 1–100, `has_more` y
  `next_cursor`; no offset.
- El path incluye `site_key`; autorización siempre vuelve a comprobar la
  membresía. Un recurso fuera del sitio autorizado responde 404 para evitar
  enumeración.

Los filtros se nombran por el dato estable que restringen. Telemetría acepta
`captured_from`/`captured_before`; ciclos acepta `active=true` para proyectar el
ciclo global actual. Cada colección conserva orden estable antes de aplicar su
cursor; no se añaden filtros por IDs numéricos legacy.

## Recursos incluidos

### Resumen de telemetría (migración Desktop B)

`GET /api/v1/sites/{site_key}/telemetry/summary` reutiliza autenticación humana,
membresía/sitio configurado, `telemetry:read` y throttle de lectura. No admite
query fields. Es una proyección global del sitio (no del cultivo seleccionado):
último valor no ausente por cada sensor, promedios de TODO el historial mediante
AVG/COUNT SQL y diez snapshots recientes. Coincide con el alcance de las
consultas actuales Desktop; no cambia el Dashboard Web filtrado por cultivo.
No descargar páginas hasta encontrar seis sensores ni promediar solo una página.

La respuesta contiene como máximo seis últimas lecturas, seis promedios y diez
snapshots, sin IDs Core. Cero participa en AVG/COUNT; promedio ausente es null
con count=0 y última lectura ausente no tiene entrada. Cada última lectura
conserva su captured_at; una respuesta reciente no rejuvenece una lectura vieja.
Empates usan event_uuid DESC, como el feed (no el ID local de Desktop).
Recent conserva snapshots Core sin valores como readings={} bajo el nuevo
SummaryMeasurement. No relaja Readings de ingestión ni cambia el feed existente,
que aún tiene deuda de contrato para snapshots vacíos. No promete snapshot
atómico entre consultas concurrentes, ni tiempo SQL constante por tener una
respuesta acotada. Sin mutaciones, caché, nuevo scheduler o fallback legacy.

| Dominio | Superficie propuesta | Semántica clave |
|---|---|---|
| Health | `GET /api/v1/health` | liveness mínimo, sin configuración interna |
| Auth | token, refresh, logout, `me` | bearer opaco, expiración y rotación |
| Catálogos | sensors, actuators, nutrients, crops, ranges | keys/units canónicas |
| Cycles | list/create/get/patch + crop-selection | UUID y un solo ciclo activo global |
| Telemetry | query + ingest batch | missing ≠ zero, UUID/UTC/device |
| Commands | list/create/get | `202 pending` no equivale a envío ni ACK |
| Dosing | manual request + applications | solicitud ≠ aplicación confirmada |
| Automation | CRUD lógico + executions | calendario local/IANA, cursor UTC |
| Alerts | list + acknowledgement | proyección; generación queda posterior |
| Sync | event batch + command feed | Edge service, receipts parciales explícitos |

## Ejemplos contractuales

`docs/api/examples/` contiene casos ejecutables, no fragmentos ilustrativos:

- válidos: command `set_state`, telemetry con cero real y sensores ausentes,
  batch sync y Problem Details;
- inválidos: command sin expiry, lectura `null` usada como sustituto de missing y
  batch sync con `event_uuid` repetido.

Los tests resuelven los `$ref` locales del OpenAPI y validan tipos, campos
requeridos, límites, enums, patrones y unicidad por `event_uuid`. Añadir o
cambiar un ejemplo exige mantener su resultado esperado en la suite.

## Catálogo inicial de errores

Todos usan `application/problem+json`; `detail` es humano y `code` es la clave
estable para clientes.

| HTTP | `code` | Cuándo aplica |
|---:|---|---|
| 401 | `auth.invalid_credentials` | Login inválido sin revelar qué campo falló |
| 401 | `auth.token_expired` / `auth.token_revoked` | Token no utilizable |
| 403 | `authorization.scope_denied` | Principal válido sin capacidad requerida |
| 404 | `resource.not_found` | Inexistente o fuera del sitio autorizado |
| 409 | `request.idempotency_conflict` | Misma key/UUID con otra intención |
| 409 | `command.lifecycle_conflict` | Transición terminal o incompatible |
| 412 | `resource.version_conflict` | `If-Match` obsoleto |
| 422 | `request.validation_failed` | Campos inválidos, con `errors` por campo |
| 429 | `rate_limit.exceeded` | Presupuesto agotado, con `Retry-After` |
| 503 | `service.unavailable` | Dependencia temporal no disponible |

La implementación puede añadir códigos específicos sin cambiar el status
semántico, pero no devolver SQL, stacks, hosts internos, topics ni secretos.

## Idempotencia y concurrencia

Las mutaciones de creación exigen `Idempotency-Key` UUID. La implementación
debe almacenar principal, sitio, operación, hash del body canónico y respuesta:

- misma key + mismo body devuelve el status/body original;
- misma key + body distinto devuelve 409 `*.idempotency_conflict`;
- UUID de dominio repetido con payload distinto también devuelve 409;
- un timeout del cliente no autoriza generar una key nueva para la misma
  intención física.

Automation usa `If-Match` con una versión entera/ETag fuerte. Un writer con
versión obsoleta recibe 412; no hay last-write-wins silencioso. Los registros
de idempotencia y sus respuestas se conservan al menos **90 días**. La ventana
offline soportada inicialmente es de **30 días**; una intención más antigua
requiere reconciliación explícita y no se reejecuta automáticamente.

## Selección atómica de cultivo (extensión aditiva, 2026-10-19)

`POST /api/v1/sites/{site_key}/crop-selection` recibe únicamente `crop_key` y
exige administrador humano activo, membresía de sitio y `cycle:write`, además
de `Idempotency-Key` UUID. Reutiliza `CycleRepository.selectCrop`, la misma
transacción Web que bloquea catálogo/ciclo: cierra el anterior y abre el nuevo
en el mismo instante UTC; elegir el cultivo actual no crea otro ciclo.
La respuesta 200 usa `CycleEnvelope`, sin IDs Core ni comandos físicos. El
servidor determina UUID/fechas/duración predeterminada/source; no acepta esos
campos del cliente. Cultivo desconocido/inactivo responde 422 sin cerrar el actual.

La selección y el registro de idempotencia usan la misma conexión/transacción
Core. Misma key/body reproduce la respuesta original incluso si otro cliente
cambió el cultivo después: no revierte esa selección posterior. Reconciliar
estado actual con `GET cycles?active=true`; no interpretar el replay como una
foto actual ni reintentar automáticamente una escritura incierta. Una intención
nueva posterior conserva la semántica Web existente (última selección aceptada),
sin nueva condición ETag ni cambio de los POST/PATCH de ciclos anteriores.
No requiere migración ni cambio del manifest Mobile; Desktop aún no la llama.

## Telemetría

Cada medición contiene `event_uuid`, `device_key`, `captured_at` y `readings`.
Una propiedad ausente significa lectura no válida/no disponible; `0` es un
valor real. `ingested_at` lo asigna el servidor y no sustituye `captured_at`.

Las respuestas GET de measurements y summary usan `SnapshotReadings`: un objeto
`{}` conserva una captura Core sin valores proyectados. El feed corrige su
antigua serialización PHP `[]` únicamente en la frontera de salida; no altera
el repository Core ni añade valores/capturas. `Readings` de ingestión conserva
`minProperties=1`, claves canónicas y números, sin admitir vacíos/null.
Mobile se alinea para aceptar `{}` sin perder cursor ni timestamps; su caché
existente conserva missing y no convierte arrays malformados a lecturas. Desktop
ya admite `{}` y solo tolera `[]` vacío para servidores anteriores. Coordinar
backend y cliente Mobile antes de aceptación conjunta; no nuevos endpoints,
DB, manifest Mobile ni fuente de datos. Verificación local:415 Laravel/3866
aserciones Windows y Linux; casos GET paginado/vacío/cero y rechazo POST vacío.

El batch acepta 1–100 mediciones y devuelve receipt por evento. Un duplicado
idéntico es éxito idempotente; un UUID con contenido diferente es conflicto.
Las columnas legacy `ph_value`, `ce_value`, `tagua_value`, `us_value`,
`tam_value`, `hum_value` se adaptan en frontera y nunca aparecen en v1.

## Commands, ACK y estado reportado

Crear un command devuelve HTTP 202 con `status_key=pending`. El lifecycle Core
permanece:

```text
pending → sent → acknowledged
pending/sent → failed
pending → expired
```

- persistencia API no es `sent`;
- publicación MQTT/lectura de feed no es ACK;
- `ACK accepted` del Arduino se conserva como evidencia, pero Core sigue
  `sent`;
- solo `ACK completed` válido permite `acknowledged`;
- `reported_state` cambia únicamente por un evento STATE válido;
- `desired_state` nunca se copia como `reported_state`.

`set_state` requiere `target_state`; `run_for` requiere `duration_ms`; ambos
requieren `command_uuid` y `expires_at`. El transporte backend↔Edge seguirá
TLS/no-retained/idempotente, pero OpenAPI no fija todavía topics MQTT.

## Dosificación

`POST dosing-requests` conserva `request_uuid`, `nutrient_key`, `amount_ml` y
expiry como una intención durable independiente. No crea una orden `run_for`:
Edge aplica posteriormente la calibración del sitio y correlaciona el
`command_uuid` físico. La respuesta 202 no crea `nutrient_applications`.
Una aplicación solo aparece tras evidencia terminal real y mantiene su propio
`application_uuid`/`applied_at`.

Core v4 persiste las correlaciones desde `dosing_requests` hacia command y
aplicación, pero Web solo crea la intención `pending`. HD-012/Edge poseen las
transiciones posteriores y deben validar que command, nutriente y actuador
correspondan antes de correlacionarlos.

Manual dosing permanece; Automation no lo reemplaza ni llama una ruta
semánticamente manual.

## Automation

La representación v1 conserva acciones `set_state`, `run_for` y
`nutrient_dose`, schedules `once`, `daily`, `weekdays`, timezone IANA, días ISO
1–7 y grace 1–3600 s. Crear una regla la deja deshabilitada; habilitarla exige
PATCH versionado. DELETE es lógico y deshabilita la regla.

`automation_executions.dispatched` solo enlaza un command aceptado por el
adaptador. No significa ACK físico. El Edge headless ejecutará una copia
versionada cuando HD-012 diseñe publicación/sync y dedupe de ocurrencias.

## Smart Rules humanas — extensión aceptada 2026-10-21

La misma API añade GET/POST `sites/{site_key}/smart-rules` y GET/PATCH/DELETE
`smart-rules/{rule_uuid}` sobre la tabla Core v7 existente, sin migración ni
segundo backend. Reutiliza `automation:read/write`, rol admin para WRITE y
membresía/sitio; no admite principal Edge. Listado UUID ascendente en páginas
1..100 con cursor firmado ligado al recurso/sitio, sin snapshot/total global.

POST exige UUID canónico e Idempotency-Key y crea siempre pausada/version1.
PATCH parcial y DELETE lógico exigen If-Match fuerte:404 si no existe la regla,
412 si la versión es obsoleta y409 `smart_rule.active_mutation_blocked` si está activa.
If-Match ausente/malformado devuelve422, igual que Automation.
No se acepta is_enabled ni existe enable/pause humano en este tramo. Una baja
no es OFF/cancelación física. El UUID no se reutiliza tras borrado lógico;
replay de la misma key/intención devuelve la respuesta original, no el estado
actual. Versión UINT32 agotada devuelve409 sin mutar.

Payload plano y schemas `HumanSmartRule*` separados del feed: nombre, claves
sensor/actuador, direction above/below, threshold/hysteresis como strings
DECIMAL(12,4) exactos (hasta4 decimales, sin notación exponencial/redondeo),
debounce0..3600, cooldown0..86400, freshness1..3600, priority0..100 y estados
enteros0/1 distintos. Campos explícitos al crear; null no reinicia un PATCH.
Solo water_pump/light/fan activos; GET conserva visibilidad de catálogos
inactivos. Respuesta devuelve4 decimales, UUID/version/timestamps sin IDs Core.
created_by_user_id permanece null: cuenta API no es usuario numérico Core.

Ni feed/schema/ETag Edge ni manifest Mobile cambian. CRUD pausado conserva
exactamente la revisión activa y no escribe commands/outbox/estado físico.
El feed sigue siendo exclusivamente de dispositivo; leer is_enabled no prueba
ejecución. No se inventa historial de umbrales usando automation_executions.

HTTP/contrato se prueba en la suite Laravel normal con SQLite memoria. Locks,
precisión y CHECK reales tienen tres pruebas adicionales reproducibles con
`scripts/verify-smart-rule-core.ps1`, que exige checkout Desktop canónico y
Docker; usa MariaDB10.6.23 temporal en RAM/loopback aleatorio, guard UUID antes
de mutaciones y limpieza del contenedor propio. No usa la DB DEV ni secretos.
Estas tres no forman parte del job Web standalone sin checkout Core; no
atribuirles una CI remota hasta ejecutarlas allí explícitamente.

## Sync/offline

El OpenAPI fija la frontera exterior mínima que HD-012 necesita:

- batch versionado con `batch_uuid`, `device_key` y máximo 100 eventos;
- cada evento tiene UUID, tipo, versión, timestamp, agregado/key y payload;
- respuesta por evento: `accepted`, `duplicate` o `rejected`;
- aceptación parcial es visible, nunca se infiere por HTTP global;
- feed de commands usa cursor; leerlo no confirma recepción/ejecución;
- el bearer Edge está ligado a un sitio/dispositivo y scopes de sync.

Los schemas particulares de cada `event_type`, backoff durable, receipt de
command al journal y resolución de conflictos pertenecen a HD-012 y se
versionarán en un catálogo específico referenciado por OpenAPI. No se
confunden Core `sync_outbox`, Edge SQLite outbox ni la tabla de idempotencia
API. HD-012 debe respetar la retención mínima de 90 días y la ventana offline
inicial de 30 días aprobadas para esta frontera.

## Compatibilidad legacy

WB-001 congeló los endpoints que usa Mobile: login, sensores, mediciones,
hortaliza actual y cambio. El rollout será side-by-side:

1. implementar `/api/v1` detrás de tests sin tocar `/api/*`;
2. migrar Mobile a tokens, keys y DTO v1;
3. medir uso legacy y mantener adapter explícito para IDs/campos antiguos;
4. retirar MQTT directo y `passwordPlain` en tareas Mobile coordinadas;
5. deprecar/eliminar legacy solo mediante issue, evidencia de cero consumidores
   y aprobación de cambio incompatible.

No se promete compatibilidad por ID de cultivo. En particular, los IDs 3/4 de
Mobile contradicen el orden Core; v1 solo usa `crop_key`.

### Matriz de transición comprobada

| Consumidor actual | Contrato legacy | Destino v1 | Regla de migración |
|---|---|---|---|
| Mobile login | `POST /api/login` sin token | `POST /api/v1/auth/token` + refresh | Migrar almacenamiento a token seguro; no persistir password plano |
| Mobile sensores | `GET /api/sensores` | `GET .../catalogs/sensors` | Adaptar IDs/nombres a `sensor_key` |
| Mobile mediciones | `GET /api/registro-mediciones` | `GET .../telemetry/measurements` | Mapear columnas legacy; conservar zero/missing y UTC |
| Mobile cultivo actual | `GET /api/hortaliza/actual` | `GET .../cycles?active=true` | Usar `crop_key`/`cycle_uuid`, nunca ID remoto |
| Mobile cambio cultivo | `POST /api/hortaliza/cambiar` | `POST/PATCH .../cycles` | Aplicar permiso y single-active guard |
| Web/Mobile actuadores | MQTT directo y estado optimista | `POST .../commands` + `GET .../commands/{uuid}` | Retirar publish directo; mostrar lifecycle y STATE real |
| Web dosing/Automation | DB/MQTT legacy | recursos v1 versionados | Migración posterior, sin crear ACK/aplicación ficticios |
| Edge simulado | `FakeCentralApi` interno | sync/events + sync/commands | HD-012 especializa eventos, identidad y retry durable |

Las rutas legacy permanecen caracterizadas por tests WB-001 hasta que cada
consumidor migre. Una retirada exige evidencia de cero consumidores y el gate
de contrato incompatible.

## Cierre de decisiones WB-002

La base v1 quedó aprobada el 2026-09-06:

1. Operator dispone de lectura y acuse de alertas; Administrator concentra
   commands físicos, dosing, ciclos, Automation y administración; Edge solo
   telemetry/sync de su propio sitio/dispositivo.
2. El access token humano dura 15 minutos y el refresh token rotatorio hasta
   30 días, con detección de reuse y revocación de familia.
3. Edge usa un principal de servicio separado y acotado. El mecanismo concreto
   de bootstrap/rotación se diseñará en la fase de seguridad del servidor y no
   autoriza secretos provisionales.
4. Idempotencia/receipts se conservan al menos 90 días y la ventana offline
   inicial es de 30 días.
5. Los schemas específicos de eventos sync se versionan en HD-012 y se
   referencian desde OpenAPI.

WB-003 y WB-004 implementan el subconjunto descrito en sus documentos de
cierre. La autenticación humana del contrato (`token`, refresh rotatorio,
logout y `me`) quedó implementada y publicada en `9ab7ee3`–`3f5e712` el
2026-09-15, con revocación de familias y rate limit. Mobile MB-002 consume y
verifica esa frontera desde `54f28c3`; las demás rutas Mobile continúan legacy
hasta MB-003. No se creó una credencial real ni se hizo deployment; bootstrap
Edge, alertas y retirada legacy siguen siendo unidades posteriores y separadas.
