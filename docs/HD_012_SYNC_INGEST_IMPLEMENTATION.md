# HD-012 — Ingestión y proyección Sync v1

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

## Verificación

- Sync focalizado: 7 escenarios de endpoint y 3 de contrato.
- Suite completa Web: 163/163 pruebas, 1682 aserciones.
- Pint: archivos modificados sin diferencias de formato.

Las pruebas usan SQLite en memoria y no migran bases persistentes. Core v5 se
validó por separado en MariaDB temporal desde el repositorio Desktop.

## Pendiente

- feed `GET .../sync/commands` con cursor firmado y scoped;
- adapter HTTPS/retry/receipts/cursor durable en Edge;
- prueba cross-repo de sync sobre transporte HTTPS real;
- credenciales, rate limits, observabilidad y deployment institucional.
