# Control authority v1 — registro central implementado, control NO activado

2026-10-25. DEC-095 acepta prioridad manual local de cinco minutos por actuador
y devolución automática. El contrato publicado entrega schema/fixtures y validadores
puros PHP/Python. Core v9 y el repository transaccional reciben ahora cambios
mediante una ruta Edge en la misma API; NO activa productores,
suscripciones MQTT, sesiones humanas, temporizadores, botones ni ejecución física.
#27 sigue abierta.
La fuente canónica está aquí; Desktop espeja los dos JSON byte a byte en
`protocol/control-authority/v1/`. Mobile no necesita otra API de identidad.

## 1. Qué problema resuelve el contrato

Una solicitud remota puede seguir sin vencer y llegar después de una intervención
presencial. Su UUID impide duplicarla, pero no demuestra que siga siendo vigente.
La expiración temporal tampoco demuestra prioridad frente a otra intención.

Cada actuador reversible tiene una generación opaca de control, identificada por
`change_uuid`. No se ordenan UUIDs ni relojes. Cada cambio refiere exactamente al
anterior mediante `previous_change_uuid`, dentro de sitio/dispositivo/actuador.
La versión que acompaña una orden central se fija al CREAR esa orden y se conserva
en DB, MQTT y catch-up. Nunca se reemplaza al publicar/reintentar/leer el feed.

Solo `water_pump`, `led_lamp` y `fan`, exclusivamente `set_state` con entero0/1.
No dosing, nutrientes, `run_for`, calibración, ALL_OFF ni scripts por analogía.
Una precondición válida no demuestra permisos humanos, enlace físico, safety,
despacho o ACK. Las comprobaciones actuales del coordinador siguen siendo necesarias.

## 2. Cambio de autoridad, no orden de actuación

`hydrobox.control-authority-change.v1`, objeto cerrado de once campos:

| Campo | Regla |
|---|---|
| `schema` | Literal `hydrobox.control-authority-change.v1`. |
| `site_key`, `device_key` | Keys canónicas3–64; deben coincidir con path, principal Edge y configuración. |
| `actuator_key` | Uno de los tres reversibles. |
| `change_uuid` | UUID RFC4122 v1–5 canónico minúsculo; productor nuevo genera UUID aleatorio. No es secreto ni permiso. |
| `previous_change_uuid` | Generación anterior exacta; null exclusivamente al inicializar. No igual al nuevo UUID. |
| `mode` | `automatic` o `local`. |
| `reason` | `initialized`, `local_command` o `local_period_elapsed`. |
| `command_uuid` | UUID original de la orden local solo para `local_command`; null en otros casos. |
| `occurred_at` | UTC real del dispositivo en formato de milisegundos; evidencia histórica, NO reloj de orden causal ni timer. |
| `hold_ms` | Entero300000 en modo local; entero0 en automático. Sin bool, float ni string coercionado. |

Transiciones cerradas:

- Primera cabeza: `initialized`, automatic, anterior/command null, hold0. No
  reemplaza una cabeza existente. Inicializar no copia estados ni mueve actuadores.
- Intervención: `local_command`, local, anterior exacto, UUID de orden original,
  hold300000. Otra orden humana nueva puede renovar el periodo con otra transición;
  repetir el mismo command_uuid o hacer polling NO lo renueva.
- Vencimiento: `local_period_elapsed`, automatic, anterior exacto que debe ser
  local, command null, hold0. Genera OTRO change_uuid: de no hacerlo, solicitudes
  creadas durante la intervención podrían pasar justo después de terminarla.

El owner Edge es el único que admite una intervención y prueba el transcurso del
periodo con evidencia local; una fecha en este DTO NO demuestra cinco minutos
transcurridos. Login/logout, cierre del visor, receipt HTTP y timestamps remotos
no vencen/renuevan el periodo ni envían OFF. El contrato no implementa el timer ni
su recuperación ante reinicio/cambios de reloj: deben probarse antes de activar WRITE.
Nunca mantener ON contra watchdog/límites/safety físicos para satisfacer el hold.

## 3. Persistencia y registro HTTP implementados

Core SQL canónico: Desktop/database, fresh version9 y migration aditiva009 desde
v8. Tablas `control_authority_changes` (hecho/receipt original inmutable),
`control_authority_heads` (cabeza scoped) y `command_authority_preconditions`
(snapshot original de orden futura). Sin backfill de generaciones para órdenes
v1. DDL MariaDB no es rollback transaccional; las pruebas de rollback son de datos.

`ControlAuthorityRepository::register` valida el contrato, bloquea una fila de
catálogo estable incluso antes de existir cabeza, resuelve duplicado exacto antes
de comparar el predecesor y guarda hecho/receipt/cabeza en una transacción. Actor
recovery y scope se verifican contra el registro local ya admitido; command ID es
único en todo el historial. No infiere una persona ni cambia estado de ejecución.
No borra hechos ni rebasa conflictos automáticamente.

`captureCommandPrecondition` exige transacción abierta y cabeza automática, guarda
el snapshot y conserva el original al repetirse. El creador interno preparado
`ControlRepository::createAuthorityCommand` lo llama dentro de la transacción
ORIGINAL, aun con MQTT deshabilitado. HTTP/SCADA todavía llaman al creador v1;
no se ha activado el camino nuevo ni una configuración para hacerlo. Nunca usarlo
para enriquecer retrospectivamente filas antiguas. FK/constraints/triggers refuerzan
scope, uso único y evidencia inmutable; validación completa y secuencia causal
pertenecen al repository. No permitir SQL directo desde un cliente.

Reutilizar owner/coordinador, SQLite y outbox/Sync existentes; no crear otro
backend, proceso de control, cola o worker. Admisión local debe guardar en una
misma transacción intención/actor originales, transición/cabeza y publicación
pendiente ANTES de I/O. Fallo de persistencia impide despacho. No reconstruir
autores desde estado actual ni modificar el registro histórico DEC-094.

La misma API expone `POST /api/v1/sites/{site_key}/sync/control-authority`, con
principal Edge activo y `sync:write` ligado al sitio/dispositivo configurados.
Requiere Core v9 aplicado explícitamente antes de un deployment autorizado;
no ejecuta migraciones ni fallback legacy. OpenAPI referencia los mismos schemas
cerrados, sin duplicarlos ni cambiar los JSON espejados. Accesos humanos, aun
admin, no pueden publicar generaciones ni elegir la precondición del backend.
`Idempotency-Key` debe ser UUID canónico idéntico a `change_uuid`: inválido/ausente
es422, distinto pero válido409. Content-Type debe identificar JSON.

Orden transaccional central requerido:

1. Autenticar/autorizar, validar objeto cerrado y limitar cuerpo a4096bytes.
   Decodificar JSON UTF-8 estricto, sin claves duplicadas ni números coercionados;
   los validadores de runtime distinguen int de float/bool además del JSON Schema.
2. Resolver recibo original por change_uuid y cuerpo/hash exactos. Un duplicado
   antiguo exitoso devuelve su recibo ORIGINAL sin volver a cambiar la cabeza.
3. Para nuevo UUID, comparar y reemplazar la cabeza exacta bajo la misma
   transacción que guarda el hecho y recibo. Dos sucesores concurrentes del mismo
   anterior no pueden ganar ambos. Otro sitio/dispositivo/actuador o cuerpo en
   conflicto no cambia ninguna cabeza. No se rebasa automáticamente al último UUID.
4. `local_command` debe corresponder a un hecho DEC-094 ya registrado con actor
   `local_recovery` y el mismo actuador/dispositivo/sitio. El productor Sync primero
   registra ese hecho, luego publica la transición. Un command_uuid solo puede
   renovar autoridad una vez en todo el historial, no solo respecto a la cabeza actual.
5. No publicar MQTT ni cambiar desired/reported/estado físico por publicar
   autoridad. Los eventos/órdenes/resultados conservan su semántica e IDs originales.

Recibo cerrado: `change_uuid`, `status=registered|duplicate`, `change_hash` SHA256
del JSON canónico ASCII con keys ordenadas/compacto, `registered_at` UTCms original.
HTTP201 registered/200 duplicate; UUID/cuerpo o predecesor en conflicto409,
forma/JSON inválido422, credencial401, scope/tipo de principal/identidad del cuerpo403,
principal inactivo o sitio/dispositivo fuera de configuración404; configuración
ausente o fallo de persistencia503 sanitizado. Cuerpo mayor a4096bytes413.
Comparte el limiter Edge existente (429 con Retry-After), sin worker nuevo.
Autenticación/autorización/configuración se verifican ANTES del cuerpo y de
consultar un recibo duplicado. Un token revocado no obtiene recibos antiguos.
Recibo = metadata durable, NO ACK físico ni prueba de que siga siendo cabeza actual.

Publicar transiciones en orden causal por actuador. Perder respuesta repite el
mismo cuerpo/UUID; nunca genera otra orden, otra fecha ni transición de reemplazo.
Restauración inconsistente del store/cadena debe detectarse como conflicto;
no copiar la cabeza remota para legitimar intenciones antiguas. Reparación
administrativa explícita, no fallback silencioso a v1 o rebase automático.

### Publicación Edge preparada (2026-10-25, todavía sin admisión humana)

SQLite Edge v9, independiente de Core v9, prepara historial y cabeza causal en
el mismo store. Conserva la intención recovery con origen explícito y encola el
cambio en el outbox existente dentro de la transacción del owner; no lo disfraza
de regla. El coordinador físico todavía rechaza ese origen, IPC/UI siguen solo
lectura y NO existe productor activo de intervenciones ni temporizador por esto.

El mismo SyncCoordinator/HTTPS publica como máximo un cambio por flush, filtrando
dependencias ANTES del límite: recibo de predecesor y, para local_command, registro
local original confirmado primero. Guarda el recibo de autoridad validado antes
de liberar resultados recovery. Otros actuadores/telemetría siguen drenando.
Respuesta perdida/reinicio repite el cuerpo/UUID originales, nunca la cabeza más
reciente ni una orden física. Conflicto/rechazo/recibo inválido termina esa entrega
y conserva pendientes sus descendientes/resultados, sin rebase o reparación
automática.401/403 no hacen fallback; transitorios/429 usan backoff/Retry-After
existentes. Registrar cambios históricos no prueba tiempo transcurrido ni permisos.

Harness test-only Edge→adapter HTTPS→Laravel mediante stdin comprueba recibos,
reinicio y ausencia de replay con DB temporales; no acredita TLS/serial/HIL real.
No cambios de contrato JSON/MQTT v1, API humana ni Core SQL en este bloque.

## 4. Solicitud ejecutable con precondición (command-request v2)

### Creación y transporte central preparados, todavía sin activación humana

`createAuthorityCommand` reutiliza el mismo creador privado que `createCommand`,
la misma conexión Core y la misma transacción. Solo admite set_state entero0/1
de los tres reversibles; sitio/dispositivo vienen de configuración del servidor,
no del cliente. UUID canónico y actuador activo; rechaza una autoridad elegida
por el llamador. Bloquea catálogo antes de insertar y mantiene el lock hasta el
commit de intención, precondición, desired_state y outbox v2 si MQTT está encendido.
Cabeza local/ausente o fallo de snapshot/desired/outbox revierte todo. Crear no
marca sent/ACK/reported ni actúa hardware.

Repetir UUID exige intención y scope originales y snapshot YA existente, incluso
si la cabeza cambió o venció el TTL. No recaptura, crea outbox ni restaura desired;
un UUID v1 o histórico local no se convierte a v2. No existe backfill/publicador
que añada la cabeza actual. El helper de captura no debe utilizarse fuera de esta
transacción para intentar completar una fila antigua.

El mismo MqttIntentOutbox añade payload_version2 y topic v2 desde la fila original
con su snapshot YA guardado. No utiliza la cabeza actual ni un UUID enviado por
el cliente. El worker existente valida contrato/metadata y compara los bytes con
la representación determinista original antes de publicar; rechaza modificaciones,
claves JSON duplicadas, ausencia de snapshot, historial edge_local y downgrade.
Reintento/lease/reconstrucción del worker conservan topic, cuerpo, UUID y fechas;
un PUBACK solo marca sent/transporte aceptado, nunca ACK físico. Reutiliza puerto,
QoS1/no-retained, TLS, configuración/backoff y cola anteriores, sin proceso nuevo.

El feed HTTPS existente entrega v1 para filas sin snapshot y v2 para las que sí
tienen precondición original. Filtra scope de v2 ANTES del límite; una fila de otro
sitio/dispositivo nunca aparece como v1. Conserva cursor, orden y semántica de
lectura sin efectos físicos. No hace lookup de cabeza ni consultas adicionales
por fila. OpenAPI referencia el schema canónico v2, sin duplicarlo/cambiarlo.
Con MQTT apagado se guarda el snapshot igualmente y el feed sigue recuperando la
orden original; encender MQTT después no crea otra orden ni un outbox retrospectivo.
Guardas v1 permiten Core anterior sin esa tabla, pero no absorben errores de DB;
crear v2 exige v9. Una publicación v1 inyectada termina con payload_conflict.
No hay llamadas HTTP/SCADA al creador nuevo: las interfaces normales siguen v1.

Auditoría de escritores para la futura activación:

- API humana y SCADA Core comparten ControlRepository; no son dos creadores.
- AutomationRepository guarda definiciones, no inserta órdenes físicas; dosing
  guarda intenciones en dosing_requests y está fuera del primer WRITE reversible.
- LocalCommandRegistrationRepository importa hechos edge_local, nunca creación v2.
- Desktop B consume la API; el repository Core legacy Desktop aún puede crear
  set_state/run_for directamente. No es compatible con una barrera activada y
  deberá quedar excluido junto al gateway MQTT legacy de Web. No se modifica aquí.
- Feed/MQTT preparados reconstruyen desde snapshot original, sin rebase.
  La activación no podrá permitir writers v1 para eludir la autoridad de Edge.

No schema SQL, ruta/API humana, worker, cola, servicio ni flag de activación nuevos.
El ingreso Edge prepara recepción v2 en el MISMO inbox SQLite y la misma ruta
MQTT/HTTPS: valida JSON cerrado/identidad, conserva bytes/UUID y comprueba TTL y
cabeza automática dentro de la transacción de recepción. Ausencia de cabeza,
modo local y generación antigua producen rechazo terminal durable; vencimiento
produce expired. Ningún rechazo revive al volver a automático, reiniciar o cambiar
de transporte. Un item válido pero vencido no bloquea el cursor HTTPS; un error
de persistencia sí impide ACK/avance. Los duplicados no añaden otro recibo.

Una coincidencia todavía queda received, sin entregar su payload al ingreso
físico v1, que perdería la precondición. Es una guarda de recepción preparada,
NO aceptación/ejecución física. command.received solo acredita transporte; el
rechazo queda en inbox/journal local. Su publicación semántica al servidor aún
está pendiente: command.failed exige evidencia física y no se fabrica uptime/ACK
para satisfacerlo. Faltan conectar el coordinador conservando la precondición,
excluir bypass v1/legacy y publicar el rechazo antes de activar el escritor humano.
Las ACL/subscripciones reales v2 y la aceptación física permanecen pendientes.
El harness stdin Laravel real→HTTPS adapter→Edge verifica snapshot original tras
intervención/devolución, rechazo persistente y dedupe tras reapertura de SQLite.
No acredita aceptación física, TLS v2 real ni un reinicio de hardware.

Nuevo envelope cerrado `hydrobox.command-request.v2`, mismo contenido/identidad/
expiración del command-request v1 y UN campo adicional `authority_change_uuid`.
Topic previsto: `hydrobox/v2/sites/{site_key}/devices/{device_key}/commands`.
El payload sigue cerrado, reversible y set_state; sin nuevos IDs de personas.
Timestamps de orden conservan UTCZ canónica sin fracción, con3 o con6 decimales
compatibles con Python3.10/PHP; fechas inválidas no se normalizan silenciosamente.
Los cambios/recibos de autoridad usan siempre3 decimales. No redondear el hecho original.

El backend estampa la cabeza automática conocida dentro de la transacción de
creación de la solicitud. Si conoce modo local/no tiene cabeza preparada, falla
visiblemente antes de crear una orden v2, sin inventar evidencia o actualizar desired.
Un feed reconstruido DEBE usar la precondición original de la fila, no la actual.

Edge requiere coincidencia exacta de sitio, dispositivo, actuador, generación
y cabeza automática, además de autenticación/transporte/TTL/safety/dedupe vigentes.
Modo local rechaza TODAS las solicitudes centrales de ese actuador, incluso una
que conozca ese UUID local. Versiones anteriores siguen rechazadas al volver a
automático aunque aún no haya vencido el mensaje. No diferir ese rechazo para
ejecutarlo al terminar el hold: conservar rechazo durable y sincronizarlo sin fake ACK.

Antes de admitir intervención local deben resolverse órdenes iniciadas/ambiguas
del actuador. Una guarda antes de `serial.send` no cancela bytes ya en tránsito
ni una escritura esperando dentro del transporte. Esa coordinación es parte de
la admisión futura, no queda demostrada por los validadores puros de este bloque.

## 5. Compatibilidad y activación

No modificar schemas/fixtures ni lectores v1; no introducir el campo en v1, ni
re-etiquetar un mensaje v1 recibido como v2. Una instalación que active la barrera
no puede permitir que MQTT v1, catch-up antiguo o un writer transicional la eludan.
Auditar todos los creadores de órdenes; persistir la precondición aun sin MQTT.
Activación explícita y coordinada API/Edge después de migraciones/pruebas; primer
WRITE local permanece bloqueado hasta que esté completa. No actualización de
Firmware ni cambio del contrato serial por preparar este documento.

Pendientes de activación: conexión del escritor humano, admisión física/publicación de rechazos v2, productor de intervenciones, timer/restart,
admisión IPC/UI con identidad local y aceptación simulada/Jetson autorizada.
Reutilizar CI existente y validar espejos; no workflows ni artefactos extra.
