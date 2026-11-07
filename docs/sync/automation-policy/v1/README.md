# Descartes por política de calendarios — Sync2/Core12

Implementación del receptor; estado de publicación/CI en el CURRENT_STATE canónico
Desktop. Comparte endpoint, permisos Edge `sync:write`, store y recibos existentes.
No crea API, tabla, worker ni migración adicionales. Core12 ya permite evento
`automation.occurrence_omitted` payload2 en batch2. No enviar a un proveedor anterior.

## Contrato

Diez campos cerrados: execution_uuid, rule_uuid, rule_version, definition_hash,
snapshot_revision, scheduled_for, action, reason, decided_at, proof. La identidad
se deriva del calendario e instante originales, sin versión en el UUID. El scope
proviene del principal/ruta; correlation_uuid y causation_uuid son NULL. Mantiene
la clave `automation-omission:{execution_uuid}`. Cualquier contenido distinto para
la misma identidad es conflicto; no convierte un descarte en orden o ACK.

* misfire: proof kind + grace_seconds original1..3600, decidido estrictamente
  después de scheduled_for + margen.
* local_priority: kind + change_uuid original con modo local y scope coincidente.
* authority_changed: kind + requested_change_uuid automático y observed_change_uuid
  descendiente causal distinto. Historial acotado1000, no cabeza actual.
* external_hold: kind + hold{actuator_key,command_uuid,updated_at,hold_until}
  original. Actuador propio o `*`, periodo contiene decidido. Mantiene UTC3/UTC6.

Las dos razones de autoridad solo permiten fan/water_pump/led_lamp. Misfire/hold
conservan acciones lógicas del feed: set_state, run_for o nutrient_dose. Cantidad
lógica como STRING canónico de3 decimales, 0.001..9999999.999 y nutriente/bomba
correspondientes. No calibra ni habilita dosificación física. Fechas restantes UTC6,
versiones/duraciones enteras; no coerciones/campos extras. Los DTO anteriores siguen
cerrados; solo el discriminador de razón de Sync2 elige esta variante. Sync1 intacto.

## Persistencia y alcance de la evidencia

Transacción/locks/recibos existentes proyectan automation_execution skipped con
acción y tiempo originales, command_id/started_at NULL. Guardan el payload íntegro.
No modifican estado deseado/reportado, heads, comandos, MQTT ni su outbox. Una edición,
baja o acción actual distinta del calendario no reinterpreta el historial. Duplicado
conserva primer recibo aun después de la ventana30d, sin repetir proyección.

Las referencias de autoridad requieren declaraciones canónicas/hash/scope/tiempo
históricos conocidos; no basta un UUID ni se consulta la cabeza de hoy. Core no
archiva todas las definiciones: hash, gracia y hold son declaraciones del Edge
vinculado, no prueba de un JSON antiguo inexistente en servidor. Hold puede reflejar
una observación sin orden central; no se fabrica registro. Si el UUID conocido
pertenece a otro actuador/scope o a un calendario, se rechaza como intervención externa.

## Verificación local

12 positivos y100 negativos compartidos PHP/Python;25 batches incluyendo los13
anteriores intactos. Python16 pruebas contractuales PASS. Laravel844/6863 aserciones
PASS32.82s, incluidos26 casos API de historia, permisos, causalidad/corrupción,
ediciones y cero efectos físicos. MariaDB10.6.23/Core12 efímera: Windows17/244 PASS9.65s,
con concurrencia real duplicado/conflicto y rollback al fallar el recibo final.
Perfil PHP Linux17/244 PASS72.09s con los mismos límites; advertencia de cache Pest
readonly al final sin afectar exit0. Ambas fixtures verificadas/limpiadas por ownership.
Pint de los archivos de esta unidad PASS. No cambios frontend ni dependencias.

Productor Edge, espera de recibos originales antes del LIMIT y recuperación de
journal/outbox son el siguiente bloque, tras publicar/verificar proveedor y fijar
su SHA. Después se podrá componer el runner en el worker existente. No despliegue,
DB persistente, Jetson ni actuación real por estas pruebas. #27 permanece abierta;
retención30d, cámara/HIL y A19–A21 conservan sus pendientes y orden.
