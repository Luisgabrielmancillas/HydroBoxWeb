# WB-003 — implementación API v1

Actualizado: **2026-09-06**

Estado: **IMPLEMENTADO Y VALIDADO LOCALMENTE — PENDIENTE DE PUBLICACIÓN**

## Frontera implementada

- cinco rutas `GET /api/v1/sites/{site_key}/catalogs/*` para crops, sensors,
  actuators, nutrients y rangos por `crop_key`;
- cuatro rutas de ciclos: listado con cursor firmado/filtro activo, creación
  idempotente, detalle y actualización por `cycle_uuid`;
- dos rutas de telemetría: consulta temporal paginada e ingesta Edge de batches
  de 1–100 eventos;
- envelope `{data, meta}` con `api_version`, UUID `request_id` y header
  `X-Request-Id`;
- errores `application/problem+json` para autenticación, scope, sitio y recurso;
- bearer Sanctum con scope y comprobación adicional de rol/membresía activa;
- `api_site_memberships` pertenece a Laravel/API;
- `api_edge_principals` separa identidad de servicio de usuarios humanos y liga
  cada principal a un sitio/dispositivo; no existe bootstrap de secretos;
- conexión `hydrobox_core` lee Core v3. Laravel no crea ni migra las tablas Core;
- `HYDROBOX_CORE_SITE_KEY` liga fail-closed la conexión Core a un sitio porque
  el esquema actual no contiene dimensión multi-sitio;
- `api_idempotency_records` es una tabla API ubicada en la conexión Core para
  confirmar intención y mutación en la misma transacción, con retención mínima
  declarada de 90 días;
- keys/UUID/UTC canónicos, ciclo activo único, zero distinto de missing y
  receipts `accepted|duplicate` se conservan en la frontera;
- `/api/*` legacy permanece intacto y su characterization test excluye
  explícitamente `/api/v1/*`.

## Verificación

- suite Web: **87/87**, 939 assertions;
- tests v1 catálogos: **11/11**, 74 assertions;
- tests v1 ciclos + telemetría: **27/27**, 109 assertions;
- Pint focalizado: **21 archivos, PASS**;
- verificador reproducible: Composer/lock, **198 archivos PHP**, Pest y Vite
  **PASS**;
- rutas: once operaciones WB-003 registradas.

El Pint global conserva la deuda legacy ya inventariada; no se mezcló una
reforma masiva de estilo con este slice.

## Límites

- no existe issuance/refresh v1 ni bootstrap/rotación de credenciales Edge;
- no se ejecutó migration ni se conectó esta implementación a una DB
  compartida/real; los tests de integración usan SQLite aislado;
- rate limiting, auditoría operacional y TLS pertenecen a seguridad/servidor;
- commands, dosing y Automation pertenecen a WB-004;
- sync/offline conserva ownership de HD-012 y no se anticipó;
- no se retiró ninguna ruta legacy.

## Siguiente acción exacta

Publicar los commits Web solo con aprobación explícita y, después, iniciar
WB-004 para commands, dosing y Automation respetando desired/reported, sent/ACK,
expiry, manual dosing y evidencia física sin fake ACK.
