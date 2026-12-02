# Recepción de hechos calendario v2 en la API existente

2026-11-04. #27/Fase31. Implementación local; publicación/CI propias por completar.
Mismo POST sync/local-commands, Edge sync:write y binding de sitio/dispositivo.
Controlador y LocalCommandRegistrationRepository seleccionan schema explícito;
v1 conserva payload, validación, ventana, recibos y comportamiento anteriores.
OpenAPI expone las dos variantes cerradas, sin otra ruta ni scope nuevo.

## Transacción y conservación

Para un UUID nuevo se importan juntos actuator_commands (edge_local/pending),
local_command_registrations (cuerpo/hash/recibo inmutables) y automation_executions
(ocurrencia/acción originales y enlace único a la orden). Fallo de cualquier
INSERT revierte los tres. Core10 y sus restricciones existentes bastan: no hay
migración, tabla, trigger de producto ni DB nueva. Unicidad de calendario/instante
impide duplicar una reserva del ejecutor anterior; no inventar otra identidad.

Regla original debe existir, incluso pausada/soft-deleted, y su versión conocida
no puede ser menor que la declarada. La acción viene del hecho original, nunca
del calendario actual: puede haber cambiado de actuador/estado. El hash de la
definición y la versión quedan preservados dentro del cuerpo canónico; son
proveniencia atestiguada por Edge, no un permiso humano ni una prueba autónoma
de que la definición siga habilitada. Edge deberá comprobar el snapshot real
antes de I/O. Esta recepción no concede un permiso para ejecutar.

La generación ORIGINAL debe existir en control_authority_changes del mismo
sitio/dispositivo/actuador y modo automático; comprobar cuerpo canónico/hash,
campos/UUID y fecha original no posterior a admitted_at. Nunca tomar la cabeza
actual o exigir que una generación histórica vuelva a ser vigente. El lock de
catálogo precede al de regla, compatible con el escritor de autoridad existente;
no modificar cabeza, desired_state, reported_state, calendario o MQTT/outbox.

DEC-028: automation_executions.dispatched indica admisión/handoff lógico
vinculado, NO ACK ni actuación. Actuator_command queda pending, sin sent_at/
acknowledged_at fabricados. No crear command central, no entrar a feed catch-up
y no volver a mandar esta historia al actuador. Conservar seis decimales para
scheduled_for/admitted_at; recibo exitoso sigue usando tres decimales.

Duplicado resuelve cuerpo/hash/scope/origen originales y su enlace de ocurrencia
antes de comprobar edad. Cambio de versión, intervención local o tiempo posterior
no reescribe el recibo ni retrocede estados físicos. Evidencia parcial dañada o
cuerpo distinto devuelve conflicto, no se reconstruye ni se cambia el UUID.
La primera importación mantiene la ventana automática de30 días existente.
Sin recibo exitoso no liberar resultados dependientes. Rechazos no son ACK.

## Evidencia y siguiente límite

Trece casos HTTP nuevos, más v1 y contrato, verifican atomicidad/rollback,
historia con cabeza local posterior, regla editada/pausada/eliminada, duplicado
tras respuesta perdida y más de30 días, privilegios, hash/scope original,
colisión de contenido y ausencia de efecto físico/desired/feed.
Cinco escenarios MariaDB sobre Core10 canónico: precisión e historial antiguo,
rollback de última inserción, colisión con ejecutor anterior y dos carreras
verdaderas (cuerpos idénticos/conflictivos bajo la MISMA identidad), con dos
procesos bloqueados por InnoDB en el
catálogo antes de liberarlos. No es prueba del arbitraje OFF entre calendarios
distintos, aún pendiente. No timers/locks simulados ni límites ampliados.

Resultados exactos Windows/Linux y CI en Desktop CURRENT_STATE.md. Logs workspace
.artifacts/recovery-20261103/calendar-receiver-*.txt. DBs/contenedores de pruebas
son efímeros, protegidos por ownership marker; ninguna DB persistente migrada,
servicio provisionado ni hardware/cámara accionados.

Siguiente: cliente/productor Edge para v2 en el MISMO outbox/Sync, versión fijada
y gate autoridad histórica publicada→registro→recibo durable→resultados. La
publicación de autoridad local_recovery necesita primero su hecho v1; no crear
un bloqueo circular con un v2 a la cabeza del outbox. Seleccionar trabajo listo
de forma acotada en el coordinador existente, sin otra cola/worker. Después
admisión/recuperación/calendario compuesto, política OFF aceptada, run_for/dosis/
omisiones y retiro del ejecutor anterior antes de cerrar A17/#27. Preparar
un receptor de historia no acredita ese ejecutor ni HIL.

Verificación final local:644 Laravel/5223 aserciones PASS45.43s Windows, incluidos
13 casos HTTP nuevos; combinado MariaDB v1/autoridad/feed/v2:38 PASS/239 aserciones
23.62s Windows. Cinco nuevos MariaDB también PASS7.18s Windows y76.05s Linux,
45 aserciones por plataforma. Linux solo avisa cache Pest no escribible por
fuente readonly, exit0; no omisiones ni timeouts ampliados. Pint/sintaxis PHP/
parser PowerShell/diff PASS. No se repiten suites sin cambios/causa nuevos.
