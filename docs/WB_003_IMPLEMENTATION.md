# WB-003 — implementación API v1

Actualizado: **2026-09-06**

Estado: **EN PROCESO — SLICE CATÁLOGOS IMPLEMENTADO**

## Frontera implementada

- cinco rutas `GET /api/v1/sites/{site_key}/catalogs/*` para crops, sensors,
  actuators, nutrients y rangos por `crop_key`;
- envelope `{data, meta}` con `api_version`, UUID `request_id` y header
  `X-Request-Id`;
- errores `application/problem+json` para autenticación, scope, sitio y recurso;
- bearer Sanctum con scope y comprobación adicional de rol/membresía activa;
- `api_site_memberships` pertenece a Laravel/API;
- conexión `hydrobox_core` lee Core v3. Laravel no crea ni migra las tablas Core;
- `/api/*` legacy permanece intacto y su characterization test excluye
  explícitamente `/api/v1/*`.

## Verificación

- suite Web: **58/58**, 826 assertions;
- tests v1 catálogos: **9/9**, 70 assertions;
- Pint focalizado: **10 archivos, PASS**;
- rutas: cinco operaciones v1 de catálogos registradas.

El Pint global conserva la deuda legacy ya inventariada; no se mezcló una
reforma masiva de estilo con este slice.

## Límites

- no existe token issuance/refresh v1 todavía;
- no existe principal Edge ni bootstrap de credenciales;
- no se ejecutó migration ni se conectó a una DB compartida/real;
- cycles y telemetry aún no están implementados;
- no se retiró ninguna ruta legacy.

## Siguiente acción exacta

Implementar `GET/POST /cycles` y `GET/PATCH /cycles/{cycle_uuid}` con un solo
ciclo activo global, cursor opaco, autorización admin para escritura,
idempotencia de creación y Problem Details; probar en SQLite sin duplicar el
DDL Core como migration Laravel.
