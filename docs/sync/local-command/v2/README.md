# Calendar intent facts: local command registration v2

Contrato puro preparado2026-11-03; receptor LOCAL implementado2026-11-04 en el
MISMO endpoint sync/local-commands, con selección explícita v1/v2. V1 intacto.
No productor Edge, worker/despacho físico ni deployment nuevos. Nunca hacer
fallback a v1 o etiquetar calendario como smart_rule/external. Detalle de
transacción/evidencia en RECEIVER.md; validar forma sola no autoriza actuación.

## Superficie exacta

schema = hydrobox.local-command-registration.v2. Campos estrictos: schema,
device_key, command_uuid, actuator_key, command_key, target_state, admitted_at,
ttl_ms, physical_session, actor y authority_change_uuid. Solo set_state para
water_pump/led_lamp/fan, target_state entero0/1 y ttl_ms entero100..60000.
Physical_session conserva boot_id, edge_session y uptime_ms de la sesión física
original. V1 y sus actores/fechas/hash/recibos no cambian.

actor contiene exactamente kind=automation, rule_uuid, rule_version entero
1..4294967295, execution_uuid, scheduled_for y definition_hash SHA256 lowercase.
El hash identifica la definición original; validarlo NO prueba que el calendario
siga activo ni que su acción coincida. La admisión debe comprobarlo contra la
copia/reserva inmutables, y el receptor nunca lo reemplazará con la definición
actual. No se transmiten usuarios numéricos, rol API o credenciales de recuperación.

authority_change_uuid es la generación automática ORIGINAL del actuador, no un
permiso por sí sola. Forma válida no acredita cadena causal, scope, vigencia,
safety, ausencia de conflictos o actuación. Debe verificarse dentro del escritor
antes de I/O. El receptor de historia verificará su cadena histórica autenticada,
no exigirá que esa generación antigua siga siendo la cabeza actual.

scheduled_for/admitted_at usan UTC Z con EXACTAMENTE seis decimales y fecha real.
No normalizar febrero30, año0, offset alternativo o una expiración fuera de año9999.
El instante programado no puede ser posterior a la admisión. TTL limita admisión,
no duración ON. El transporte/receptor conserva el límite existente de4096bytes.

Identidades deterministas (UUIDv5 con namespace URL estándar):
- execution_uuid = UUID5(URL, hydrobox:automation-occurrence:v1:{rule_uuid}:{scheduled_for}).
- command_uuid = UUID5(URL, hydrobox:automation-command:v1:{execution_uuid}).

La versión NO participa en esas identidades: editar no permite ejecutar otra vez
el mismo calendario/instante. Command y execution son UUID distintos. Un conflicto
de contenido/versión/autoridad bajo igual identidad no se sobrescribe ni se
resuelve inventando otro UUID. Conservar snapshot completo en el ledger existente.

## Recibo e integración posterior

intent_hash usa el JSON canónico ASCII existente (claves ordenadas recursivamente,
sin espacios); incluye autoridad/actor/fechas originales. Recibo conserva cuatro
campos: command_uuid, status registered|duplicate, intent_hash, registered_at
UTC con tres decimales. No acepta accepted/acknowledged/estado físico. Validar
recibo contra los bytes originales; nunca recapturar actor/generación al reintentar.

El receptor local amplía el MISMO endpoint con selección explícita por schema,
misma identidad/scopes Edge y binding de sitio/dispositivo. Guarda intención,
procedencia y enlace de ocurrencia atómicamente usando tablas existentes. Duplicado
resuelve historial original aun tras pausa/edición/baja; no modifica desired_state,
no entra al feed/MQTT de órdenes centrales y no genera ACK. Publicar receptor
compatible antes del productor. El rollback debe dejar cero importación parcial.

El receptor no cambia Core10/SQLite12 ni sus tablas. OpenAPI de la ruta actual
anuncia oneOf v1/v2; no se modifica schema v1 ni se abre otra ruta. Run_for/nutrient_dose/calibración y registro
de ocurrencias omitidas requieren sus siguientes tramos antes de cerrar A17/#27;
no inferirlos de este contrato set_state ni dejar un segundo ejecutor activo.

## Pruebas

Dos hechos positivos con UUID/hash iguales en PHP/Python,54 mutaciones negativas,
reordenación/inmutabilidad, separación v1/v2, identidad de dispositivo, fechas/
expiración/tipos, futuro con UUID coherente y recibo ajeno/alterado/ACK ficticio.
Fixtures y schema espejo byte a byte en Desktop/protocol/local-command/v2.
La CI unificada valida mirrors y pin Web; ninguna prueba abre hardware o DB real.

Verificacion inicial:62 PHP focales/472 aserciones PASS2.53s en Windows, incluyendo
contrato nuevo/v1, autoridad y endpoint v1. Once casos Python nuevos/v1 PASS en
Windows0.015s y Linux0.058s. Pint/compile/mirrors PASS. La prueba HTTP conserva
los registros completos de la base efimera antes/despues, sin asumirla vacia.
Continuidad Desktop registra el resultado Linux PHP final y los SHA de esta unidad.
