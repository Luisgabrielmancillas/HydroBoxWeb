# WB-004 — auditoría de commands, dosing y Automation

Actualizado: **2026-09-06**

Estado: **AUDIT COMPLETA / HARD GATE RESUELTO CON OPCIÓN A**

## Alcance contractual

El OpenAPI aceptado define diez operaciones WB-004:

- listar, crear y consultar commands;
- crear una solicitud de dosificación manual;
- listar, crear, consultar, actualizar y eliminar lógicamente Automation;
- listar ejecuciones de Automation.

`/sync/commands` no pertenece a este bloque: sus eventos, receipts y cursores
continúan bajo ownership de HD-012.

## Mapeo confirmado

### Commands

Core v3 ya contiene `actuator_commands` y `actuator_states`. La API puede
registrar `set_state` o `run_for` como `pending`, conservar el UUID/expiry y
actualizar solo `desired_state` para `set_state`. No publicará MQTT ni marcará
`sent`; WB-007/HD-012 incorporarán el transporte.

La proyección puede exponer `reported_state` actual. Core no conserva
`accepted_at`, `completion_basis` ni un `error_code` separado: esos campos deben
permanecer `null` cuando no exista evidencia persistida y nunca inferirse de
`sent` o del target solicitado.

Los IDs de usuarios Laravel y Core no son una identidad compartida. WB-004 no
copiará un ID numérico Web a `requested_by_user_id`; el principal queda
auditado en el registro API de idempotencia hasta diseñar identity mapping.

### Automation

Las cuatro tablas Automation Core v3 representan acciones, calendario,
weekdays e historial. El OpenAPI exige versión y `If-Match`, pero
`automation_rules` no tiene columna `version` y Desktop no incrementa una.

Diseño derivado: una migration Core aditiva deberá introducir versión entera y
Desktop/API deberán incrementarla de forma atómica en toda mutación. Fresh
install, upgrade, tests SQL y regresión Desktop son obligatorios antes de
activar PATCH/DELETE v1. No se usará `updated_at` como ETag débil.

### Dosing — contradicción que requiere decisión

La request v1 contiene `nutrient_key`, `amount_ml`, `command_uuid` y expiry,
pero Core solo puede persistir una orden física `run_for(duration_ms)`. Convertir
ml a milisegundos requiere calibración del sitio. Por `DEC-006`, esa calibración
pertenece a Edge/Hardware, no a Web/API ni al Core lógico.

El `DosingService` Desktop contiene referencias temporales recuperadas; son
explícitamente transicionales y no se pueden copiar al servidor. Core tampoco
tiene una tabla durable de intención de dosis pendiente. Por tanto, hoy no es
posible cumplir simultáneamente el body v1, la respuesta `CommandEnvelope`, la
durabilidad offline y el ownership físico sin inventar una duración.

## Opciones del HARD GATE

### Opción A — intención de dosing durable (recomendada)

Versionar el contrato para que `POST /dosing-requests` cree una entidad lógica
durable con amount/nutrient/expiry y estado propio. Edge consume la intención,
aplica su calibración y la correlaciona con el `actuator_command` físico. Esto
requiere diseño Core v4+, schema/respuesta OpenAPI específicos y coordinación
con HD-012, pero conserva offline, idempotencia y separación de capas.

**ACEPTADA el 2026-09-06.** Su implementación y evidencia se documentan en
`WB_004_IMPLEMENTATION.md` y `DEC-053`.

### Opción B — diferir dosing hasta disponer de Edge online

Implementar commands y Automation ahora y posponer el endpoint de dosis hasta
que exista transporte API↔Edge y calibración real. Evita un modelo incorrecto,
pero WB-004 permanece parcial y la operación manual depende de disponibilidad
online.

### Opción C — conversión en Web con constantes Desktop (rechazada)

Duplicaría configuración física temporal en el servidor, divergiría por sitio
y podría activar una bomba durante un tiempo incorrecto. Contradice `DEC-006`
y no se implementará.

## Trabajo seguro posterior a la decisión

1. Implementar commands con UUID/idempotencia/expiry y lifecycle `pending`.
2. Diseñar e implementar la versión Automation en migration Core separada.
3. Implementar CRUD/listados Automation con ETag fuerte y soft delete.
4. Implementar dosing según la opción aceptada, sin crear
   `nutrient_applications` antes de evidencia física.
5. Ejecutar tests Web, Desktop Python/SQL, fresh install y upgrade aislado.

Esta auditoría no ejecutó migrations sobre una DB compartida, deployment,
secretos, MQTT real ni hardware físico. Cualquier implementación posterior
debe conservar esos límites y respetar el HARD GATE documentado.
