# Omisiones de calendario: contrato puro preparado

2026-11-04. #27/Fase31. AutomationOmission en Support/SyncV2 y su espejo Python
solo validan cuerpos/hashes. NO receptor, evento HTTP ni batch v2 activados;
Sync v1 continúa rechazando automation.occurrence_omitted y su enum no cambia.
Core10/SQLite13 intactos. No productor/outbox adicional ni I/O físico.

Payload cerrado de13 campos: execution_uuid, rule_uuid, rule_version,
definition_hash, scheduled_for, actuator_key, target_state, snapshot_revision,
winner_execution_uuid, winner_command_uuid, authority_change_uuid, reason,
decided_at. Solo simultaneous_off/redundant_state inicialmente, realmente
registradas por el ingreso; no rellenar otras omisiones con datos ficticios.
Tiempos reales UTC6, decisión no anterior al horario, estado/versión enteros
estrictos sin bool/float/string; UUID/sha256 canónicos. Ocurrencia y orden ganadora
deterministas, perdedora distinta. Forma/hash válidos no prueban autorización,
existencia del ganador ni admisión física: receptor deberá comprobar Core.

Idempotency key automation-omission:{execution_uuid} no incluye motivo/versión;
una edición modifica hash, no crea identidad que permita reescribir el hecho.
El futuro mapper usará event_uuid_for existente con sitio/dispositivo y esa clave.
Conservar generación ORIGINAL desde registro ganador, no cabeza/reloj actuales.

Tres vectores positivos con registro v2 ganador válido,49 mutaciones negativas,
hashes/esquema idénticos PHP/Python. PHP36 focales/421 aserciones PASS0.90s Windows
y13.74s Linux; incluyen seis nuevos, Sync v1, registro v1/v2 y autoridad. Python12
focales PASS0.037s Windows/0.036s Linux, seis nuevos. Pint/compile/diff PASS. Linux
PHP solo avisa cache Pest no escribible por fuente readonly, exit0. No DBs/servicios
persistentes, secretos, despliegue ni hardware afectados. Un fallo inicial de ruta
al escribir los archivos se corrigió antes de estas pruebas; no cambió producto.

Siguiente: implementar batch v2 EXPLÍCITO en MISMO sync/events preservando v1,
namespace de batch v2 separado y mismos eventos/recibos antiguos. Core11 temporal
para ampliar catálogo necesario, receptor/proyección skipped sin command/ACK,
validando historia original del ganador. Provider primero/pin, productor después.
Diseño completo Desktop docs/project/DESKTOP_CALENDAR_OMISSION_SYNC_DESIGN.md;
CURRENT_STATE conserva SHA/CI. Run_for/dosis/otras omisiones/composición, cámara,
HIL y A19–A21 pendientes. #27 permanece abierta.
