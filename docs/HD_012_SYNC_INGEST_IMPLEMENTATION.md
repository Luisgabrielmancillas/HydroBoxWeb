# HD-012 — Ingestión, proyección y catch-up Sync v1

Estado: **IMPLEMENTED LOCALLY / NOT DEPLOYED**

## Alcance

`POST /api/v1/sites/{site_key}/sync/events` recibe batches del principal Edge
autenticado. Requiere scope `sync:write`, coincidencia de sitio/dispositivo y un
`Idempotency-Key` canónico igual a `batch_uuid`.

La implementación usa las tablas Core v5 `sync_ingest_batches`,
`sync_ingest_events` y `sync_event_receipts`. El hash canónico ignora el orden de
propiedades JSON, preserva el orden de arrays y diferencia valores numéricos. Un
batch idéntico o un event UUID idéntico devuelve `duplicate` sin reproyección;
la reutilización conflictiva del batch usa HTTP 409 y la del evento produce
`sync.event_payload_conflict` sin alterar el receipt original.

Cada evento válido y su proyección se confirman dentro de la misma transacción.
Los errores permanentes contractuales/de dominio generan un receipt durable
`rejected`; un error inesperado de infraestructura revierte la petición y no se
presenta como rechazo permanente.

## Proyecciones

- `telemetry.measurement_captured`: crea batch y únicamente valores `ok`; cero
  se conserva, `missing|error` no crea una fila.
- `command.received|accepted`: puede avanzar `pending` a `sent`, nunca a ACK.
- `command.completed`: avanza un command no terminal a `acknowledged`.
- `command.failed`: avanza un command no terminal a `failed|expired`.
- `actuator.state_reported`: actualiza solo reported/availability/timestamps y
  omite evidencia anterior a la ya proyectada.
- `dosing_request.received`: comprueba la intención; no calibra ni aplica.
- `nutrient.applied`: valida request/nutriente/actuador/ml, registra la aplicación
  real y correlaciona `dosing_requests.command_uuid` sin fabricar un command.
- `device.health_reported`: queda en el event log; su read model operativo se
  construirá en la fase de observabilidad.

Los commands terminales no retroceden. La ventana automática acepta eventos de
hasta 30 días; evidencia anterior recibe `sync.window_exceeded`.

## Feed catch-up

`GET /api/v1/sites/{site_key}/sync/commands` requiere principal Edge con scope
`sync:read` y coincidencia con `HYDROBOX_CORE_DEVICE_KEY`. Core v5 aún no incluye
routing multi-device en sus tablas de dominio, por lo que esta configuración
liga de forma fail-closed el sitio al único Edge autoritativo actual.

El feed combina commands `pending|sent` y dosing requests `pending` todavía
vigentes en orden ascendente `requested_at + kind + UUID`. Cada item es el mismo
envelope inmutable MQTT v1, de modo que MQTT y HTTPS convergen en el mismo inbox
Edge. El cursor HMAC es opaco y está ligado a versión, endpoint, sitio y
dispositivo; también se devuelve al alcanzar el final para conservar el punto
incremental de polling. Una página vacía conserva el cursor recibido.

Leer el feed no cambia `status_key`, `sent_at`, aceptación, ACK ni evidencia
física. Los terminales y expirados se excluyen; Edge seguirá siendo responsable
de persistir la página antes de avanzar el cursor y de deduplicar UUIDs antes de
cualquier ejecución.

## Verificación

- Sync focalizado: 11 escenarios de endpoints y 3 de contrato.
- Suite completa Web: 167/167 pruebas, 1754 aserciones.
- Harness Edge↔Laravel: 1/1 con catch-up, pérdida de response, retry/restart,
  duplicate, conflicto, receipts mixtos y cursor durable.
- Pint: archivos modificados sin diferencias de formato.

Las pruebas usan SQLite en memoria y no migran bases persistentes. Core v5 se
validó por separado en MariaDB temporal desde el repositorio Desktop.

## Pendiente

- credenciales/bootstrap/rotación del principal Edge y rate limits operativos;
- read models, métricas y alertas integrales de las fases de observabilidad;
- endpoint, TLS/PKI e infraestructura institucional desplegados.

El adapter HTTPS, retry/receipts/cursor durable Edge y la matriz cross-repo
están implementados localmente. El bridge es exclusivo de tests y no abre un
servicio productivo.
