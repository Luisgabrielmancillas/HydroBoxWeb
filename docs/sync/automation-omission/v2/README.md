# Omisiones temporizadas: evento payload2

Proveedor implementado y verificado localmente; verificar CURRENT_STATE canónico
Desktop para SHA/CI antes de publicar el consumidor.
Misma ruta POST /api/v1/sites/{site_key}/sync/events, principal Edge y sync:write,
batch payload_version2. El evento automation.occurrence_omitted declara su propia
payload_version2; batch y evento son versiones distintas. Batch1/evento omisión1
conservan formas cerradas. No fallback ni conversión silenciosa.

## Formas cerradas

Diez campos comunes: execution_uuid, rule_uuid, rule_version, definition_hash,
scheduled_for, actuator_key, duration_seconds, snapshot_revision, reason, decided_at.
Solo run_for lógico de fan/water_pump/led_lamp. Duración UINT32 del historial,
no autorización para superar límites de registro/sesión/safety del hardware.

simultaneous_off / redundant_duration añaden winner_execution_uuid,
winner_command_uuid y authority_change_uuid (13 campos). Correlation UUID del
evento debe ser la orden ganadora original. Se comprueban registro canónico,
hash, scope, acción/duración de ganador y su autoridad automática histórica.

duration_conflict añade witness (11 campos). El testigo cerrado contiene
execution_uuid, rule_uuid, rule_version, definition_hash, snapshot_revision y
duration_seconds: otra ocurrencia del mismo instante/snapshot con duración
diferente. Correlation UUID NULL: no existe una orden ganadora. Elegir el menor
UUID de ocurrencia original de duración diferente mantiene selección estable.
No se transporta el grupo entero; cada evento tiene tamaño acotado.

Identidad de evento/clave automation-omission:{execution_uuid} no cambia al
editar o reiniciar. Contenido distinto para la misma identidad es conflicto.
Timestamps UTC6, campos desconocidos/tipos coercibles/identidad incongruente
se rechazan. El receptor conserva el primer recibo antes de la ventana de edad.

## Persistencia y límites de la evidencia

Requiere Core12/migration012 canónica Desktop antes de publicar payload2. Esa
migration solo amplía el CHECK de versión de evento para este tipo;34 tablas/1
vista intactas. No migrar automáticamente una DB existente. Tests siempre sobre
SQLite memoria o MariaDB efímera; esta preparación no despliega servicios.

Cada omisión crea automation_execution skipped con duración original, sin
actuator_command_id/started_at. No modifica estado deseado/reportado, outbox de
órdenes, MQTT, feed de ejecución ni genera ACK físico. El motivo queda en
error_message; el payload íntegro y hashes quedan en el recibo/evento original.
Los dos miembros de un conflicto pueden llegar en cualquier orden.

Core conserva identidad/techo de versión actual de los calendarios; no archiva
todas sus definiciones anteriores. Los hashes/duración de un conflicto sin
ganador son hechos del dispositivo autenticado, no prueba central de que una
versión antigua tenga un JSON que el servidor pueda rehashar. No reinterpretar
la acción actual tras editar/deshabilitar/eliminar. Una omisión con ganador sí
se vincula a su registro/autoridad inmutables conocidos. Historial no autoriza I/O.

Véanse Desktop/docs/project/DESKTOP_TIMED_OMISSION_SYNC_DESIGN.md y
DESKTOP_CALENDAR_STATE_ARBITRATION.md. Productor, admisión run_for/runner, HIL y
alineación final de vistas siguen pendientes hasta su evidencia correspondiente.

## Evidencia de verificación

Core12 SQL canónico b1554ed:25 fresh/upgrade11, cadenas históricas27/35/24 y
registro local45 PASS sobre bases efímeras. Proveedor Laravel700/6136 aserciones
PASS39.78s, incluidos historial/duración/motivo sin reinterpretar reglas editadas.
MariaDBWindows14 nuevas/159 PASS13.07s; perfilLinux64/521 PASS410.94s con
concurrencia y rollback reales, mismos límites. El warning final de cache Pest
readonly no cambió exit0. Contratos SDK775 enumerados por plataforma PASS con
skips esperados,19 comprobaciones espejo y Mobile28 operaciones intactas.
No prueba física/arm64, migración de DB persistente ni despliegue por estos tests.
