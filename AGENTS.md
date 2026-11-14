# HydroBox Web/Backend — Continuidad para agentes

## Coordinación IA — 14 de noviembre de 2026

Antes de trabajo IA compartido, leer ../Desktop/docs/project/AI_WORKSTREAM_COORDINATION.md
o su versión en la rama de integración de HydroponicSystem. IA usa rama propia y
docs/ai/; no toma #27/paridad ni modifica contratos/Core/runtime sin reparto acordado.
Las autorizaciones históricas de push/servidor de este archivo no se transfieren
a otra cuenta/sesión. No compartir .env, bases ni credenciales con el paquete.

## README actualizado para colaboración IA — 2026-11-10

Solicitud del dueño: README de las tres apps y publicación de lo ya probado,
con excepción de cuota solo para esta tarea. Cambios documentales: arquitectura
API/Core12, conexiones MariaDB compartidas, locks, cámara local/remota y límites
de paridad. Guía IA canónica enlazada en Desktop; no contrato/YOLO implementados.
Enlaces/config/manifiestos contrastados; diff revisable antes de publicar. No
código, migración, lock ni despliegue modificados. infra/ ajeno permanece fuera.
SHA/CI/checkpoints globales en CURRENT_STATE de Desktop. Después vuelve la pausa.

## Cámara local bajo sesión API normal — 2026-11-10

Diseño Desktop/DESKTOP_NORMAL_LOCAL_CAMERA_DESIGN aprobado explícitamente para
implementación/pruebas locales y pushes ordinarios; NOdeploy/redreal/secretos.
Proveedor nuevo LocalCameraGrantService/Controller, dosrutas camera-local opt-in
defaultfalse, CryptAPP_KEY existente, scope/site/device/nonce/familia y verificación
viva<=1s. Sin tabla/migration/cuenta/WHEPdemand. Contrato docs/api/LOCAL_CAMERA_GRANTS.md.
37 nuevas+29regresiones focales PASS; suiteLaravel completa881 PASS6925asserts
33.91s, SQLite memoria; Pint/diffPASS. MEDIA2/receptor/Home/Desktop pendientes:
API sola NO acredita anti-replay de canal ni cámara en login normal funcionando.
Web/infra/C02 ajeno SINCOMMIT se preserva. Estado/push/CI en CURRENT_STATE Desktop.

## Autonomía vigente — autorización2026-11-04

El usuario autorizó trabajo continuo y push ordinario sin confirmar cada
checkpoint: Desktop origin/feature/db-v2; Web/Mobile origin/feature-valencia,
solo dentro de la tarea vigente y con pruebas/revisión/contexto por publicación.
Consultar cuota real5h/semanal y parar si alguna queda en10% o menos. La orden
«para» exige checkpoint seguro y pausa hasta nueva instrucción de continuar.
No detenerse solo por terminar subfase/CI o tener un push ordinario listo.
Detalles y excepciones: Desktop/docs/project/CODEX_AUTONOMOUS_POLICY.md desde
la raíz del workspace (en Desktop: docs/project/CODEX_AUTONOMOUS_POLICY.md).
Esta autorización satisface las menciones genéricas de «push con autorización»
de este archivo; no autoriza force push, merge/deploy, secretos, hardware o
cambios incompatibles fuera de su gate. No crear agentes/threads adicionales
por esta política ni prometer ejecución tras apagar/suspender la laptop.

Este repositorio es una de las tres aplicaciones principales de HydroBox. Cuando se trabaja desde el workspace completo, la documentación canónica está en `../Desktop/docs/project/`; comenzar por `CURRENT_STATE.md`, `DECISIONS.md`, `ROADMAP.md` y `ARCHITECTURE.md`, y usar `PROJECT_CONTEXT.md` para contexto amplio.

## Inicio de sesión

1. Ejecutar `git status --short`, `git branch --show-current` y `git log -5 --oneline --decorate`.
2. Preservar cambios locales y contrastar documentación con código real.
3. Confirmar el alcance antes de modificar migraciones, API, MQTT o autenticación.
4. Actualizar el estado canónico del Desktop al cerrar una etapa del proyecto compartido.

## Omisiones de calendario — receptor Sync v2 / Core11

La misma ruta Sync events acepta batch v2 explícito; v1 sigue cerrado/intacto.
Los eventos existentes conservan validadores/UUID/recibos anteriores. Omisión
nueva requiere registro ganador, autoridad automática histórica y ejecución
originales. Proyecta skipped sin command/ACK ni estado/MQTT. Core11 amplía solo
los dos CHECK necesarios; aplicar migration011 únicamente con despliegue explícito,
no auto-migrar ni asumir actualizada la DB DEV. Productor set_state publicado Desktop3be28d3; runner global pendiente.
Pruebas solo bases temporales. Estado/SHA/CI en CURRENT_STATE canónico Desktop;
contrato y límites en docs/sync/v2/README.md y diseño canónico de omisiones.

## Hechos temporizados de calendario v3 — 2026-11-05

Misma ruta sync/local-commands/credencial Edge: formato explícito v3 para
run_for de fan/water_pump/led_lamp, duration_ms entero múltiplo1000. V1/v2 cerrados.
Core11 ya tiene columnas de duración; sin otra migration. Receptor histórico
atómico y duplicado original sin MQTT/feed/estado/ACK. Edge metadata no habilita
admisión física: DEC-100 ya aceptó omitir duraciones distintas y priorizar OFF.
La admisión/runner y visibilidad final todavía requieren integración/pruebas.
No ampliar dosificación ni Smart Rules ni copiar calibraciones provisionales.
Contratos/pruebas en docs/sync/local-command/v3 y estado exacto en CURRENT_STATE.

## Omisión temporizada payload2/Core12 en preparación

La misma ingesta Sync2 acepta explícitamente evento omisión payload2: run_for
omitido por OFF/redundancia o conflicto sin ganador con testigo original acotado.
DEC-101 extiende con ON1/temporizada y testigo opuesto, ambos omitidos sin
ganador ni duración ficticia. Core12 amplía SOLO CHECK de versión para ese evento; no auto-migrar DB real.
V1 permanece cerrado; proyección skipped sin comando/ACK/estado/MQTT nuevos.
Core no archiva todas las definiciones antiguas: distinguir hechos declarados
por Edge de validación de registro/autoridad inmutables de un ganador. No
comparar acción actual para reinterpretar historia. Ver docs/sync/automation-omission/v2
README y CURRENT_STATE canónico para publicación/CI; productor aún pendiente.

## Historial de descartes por política — 2026-11-06

Receptor preparado en MISMA Sync2/Core12 con variante cerrada payload2 por razón:
misfire/local_priority/external_hold/authority_changed. Acción y prueba originales,
sin comando ganador/ACK ni estado/MQTT nuevos; registro skipped y recibo atómicos.
Referencias causales se validan en historial original, no head actual; hechos de
definición/hold declarados por Edge no equivalen a rehash de JSON histórico ausente.
No nueva migration. Contrato en docs/sync/automation-policy/v1/README.md; estado/CI
canónico Desktop. Publicar/verificar proveedor antes de consumidor/productor.
C02 Web/infra/c02 permanece separado local SIN COMMIT; no incluirlo en esta unidad.

## Stack real auditado

- PHP `^8.2`, Laravel `^12`, Blade, Tailwind, Alpine y Vite.
- Sanctum, Chatify, DomPDF y `php-mqtt/client` están declarados. Traducción externa
  retirada por solicitud del usuario (2026-10-25), incluyendo selector, observador,
  endpoint y dependencias exclusivas; conservar las traducciones internas de Laravel.
- Pest/PHPUnit en `tests/`; scripts Composer `dev` y `test`; scripts npm `dev` y `build`.
- Modelos y 23 migraciones actuales usan esquema legacy (`actuadores`, `sensores`, `config_sensores`, `registro_mediciones`, `seleccion_hortalizas`, etc.).
- Hay rutas API/MQTT legacy **TRANSITIONAL** y una API central `/api/v1`
  implementada incrementalmente sobre Core v6; no confundir ambas superficies.
- WB-001 está implementado: `.env.example` y el entorno de tests
  son sanitizados; `vendor/` y `node_modules/` permanecen locales/ignorados.
- La verificación canónica es `scripts/verify-web.ps1`; usa SQLite en memoria,
  ejecuta los contratos Mobile legacy y compila Vite desde los locks.

## Reglas específicas

- Mobile consume `/api/v1`. El código de rutas Mobile legacy se conserva solo
  para rollback explícito y sus contratos no deben cambiar silenciosamente.
- La arquitectura objetivo es API central autenticada/autorizada; clientes no acceden directamente a MariaDB.
- Las rutas `/api/*` legacy y la API separada de Chatify están deshabilitadas
  por defecto. Solo se registran temporalmente con
  `HYDROBOX_LEGACY_API_ENABLED=true` o
  `HYDROBOX_CHATIFY_API_ENABLED=true`; registrar el motivo y la ventana de
  rollback. `/api/v1` exige Sanctum, scopes, rol y sitio salvo emisión y
  refresh. Chatify Web autenticado permanece en `/chatify`.
- No ejecutar migraciones contra una DB compartida/desconocida. No adaptar aún el esquema legacy a DB v2 sin diseño y tarea explícita.
- MQTT directo desde Web es transicional; comandos futuros requieren IDs, expiration, deduplicación y ACK real.
- No crear un cuarto repo API por defecto; la API central v1 aceptada pertenece
  a este backend Web.
- No leer/publicar `.env`, tokens, passwords o claves. Usar placeholders abstractos.
- Entorno local unificado (solicitud 2026-10-25): `DB_CONNECTION=hydrobox_web`
  reutiliza la configuración MariaDB de `hydrobox_core`, misma base `hydrobox`,
  con tablas Laravel `web_*`. Core sigue sin prefijo. Dos cuentas y una membresía
  trasladadas desde SQLite con IDs/UUID/hashes intactos. SQLite original queda
  como respaldo inactivo; no es la conexión local normal. Ver
  `docs/LOCAL_SHARED_MARIADB.md`. Nunca usar migrate:fresh/db:wipe sobre esta
  base compartida; tests continúan aislados en SQLite memoria/MariaDB efímera.
- Las guardas de origen local requieren Core v8 antes de desplegar esta revisión
  sobre una DB existente. SQL canónico en Desktop/database; sin auto-migración ni
  despliegue real. El endpoint Edge de registro importa hechos sin despacho;
  productor local/WRITE offline siguen pendientes. Ver docs/sync/local-command/v1/README.md.
- Core v9 prepara autoridad causal y snapshots originales; migration009 canónica
  en Desktop/database. Registro Edge POST sync/control-authority implementado,
  sin productor ni escritor v2: no activar ni rellenar órdenes antiguas. Registro
  es metadata durable, no control ni ACK. Ver docs/sync/control-authority/v1/README.md.
- Core10 amplía el CHECK Sync para command.rejected; receptor local implementado
  sobre el mismo endpoint, sin ACK/estado físico ni publicación MQTT. Requiere
  migration010 canónica antes de publicar el evento; no auto-migrar. Productor
  Edge aún pendiente. Ver docs/sync/v1/COMMAND_REJECTIONS.md y DEC-096.
- Creación v2 interna preparada en ControlRepository::createAuthorityCommand:
  misma transacción para intención/snapshot/desired/outbox si MQTT habilitado,
  sin llamada HTTP/SCADA. Mismo feed/worker conservan versión/bytes/scope
  originales; nunca recapturar ni convertir filas v1. Edge prepara recepción/
  rechazo durable v2 en inbox común MQTT/HTTPS, sin handoff físico ni publicación
  del rechazo al servidor: completar esos límites y excluir bypass legacy antes de activar
  DEC-095. No otro worker/cola/servicio ni flag de activación.

- Feed de calendarios Edge preparado localmente: GET sync/automations exige
  sync:read de Edge y binding Core de sitio/dispositivo. Snapshot habilitado,
  orden/revisión/ETag/cursor propios, sin next_run_at/IDs Core ni ejecución.
  Una consulta SQL incluye weekdays. No activar otro scheduler ni hacer pasar
  calendarios por actores smart_rule/external. Core10 sin cambios; ver
  docs/sync/automation/v1/SPEC.md y continuidad Desktop para publicación/CI.

- Calendarios: registro v2 de set_state reversible preparado con receptor LOCAL
  en MISMO endpoint, v1 intacto. Intención edge_local/pending, procedencia y
  ocurrencia se importan atómicamente con autoridad histórica original; cabeza
  actual/desired/feed/MQTT no cambian. Dispatched de ocurrencia es handoff lógico,
  no ACK físico. Core10 intacto; productor/ejecución Edge aún pendientes. Ver
  docs/sync/local-command/v2/RECEIVER.md y continuidad Desktop antes de componer.

## Flujo y verificación

```text
AUDIT → DESIGN → IMPLEMENT → TEST → VERIFY → COMMIT → CHECKPOINT → AUTHORIZED PUSH → CI → CONTINUE
```

Después de disponer de dependencias y cuando el alcance lo permita, ejecutar tests Laravel y build frontend relevantes. Revisar `git diff --check`, diff completo y staging explícito. No hacer commit/push sin autorización.

WB-002 dispone de un diseño **ACCEPTED** en
`docs/API_V1_DESIGN.md`, `docs/API_SECURITY.md` y `docs/api/openapi.json`, con
ejemplos contractuales. La autenticación humana ya implementa token, refresh
rotatorio, logout y `me`; access dura 15 minutos y refresh 30 días. Reuse revoca
la familia, y cambios de password/rol, suspensión o baja revocan todas las
familias. Los secretos solo se almacenan hasheados en servidor. `DEC-073`
autoriza el cierre default-off de las superficies legacy, no su eliminación:
retirar su código/DB aún requiere evidencia operacional de cero consumidores.

WB-004 está implementado en `b0b2b4a`: commands permanecen `pending` sin fake
ACK, dosing persiste una intención durable en ml para calibración posterior en
Edge y Automation usa ETag/versionado fuerte. No promover esos estados a
evidencia física ni retirar `/api/*` legacy fuera de su fase específica.

WB-005 tiene diseño completo en `docs/WB_005_INFRASTRUCTURE_DESIGN.md` y un
runbook parametrizado en `docs/runbooks/UNIVERSITY_SERVER_OPERATIONS.md`.
Continúan pendientes el runtime autorizado, datos del servidor, DNS/TLS,
secretos, RPO/RTO, manifests y cualquier deployment real. No inventar esos
datos ni interpretar el diseño como infraestructura ya provisionada.

WB-006 está implementado y publicado. Landing,
Dashboard, Comparación, Notificaciones, Historial/PDF, Gestión de hortalizas y
SCADA usan
por defecto ports Core configurados con
`HYDROBOX_WEB_DOMAIN_SOURCE=core`; `legacy` es únicamente un rollback explícito
y nunca un fallback automático. Consultar
`docs/WB_006_LEGACY_AUDIT.md`, `docs/WB_006_TRANSITION_DESIGN.md` y
`docs/WB_006_IMPLEMENTATION.md`; la frontera de retiro está clasificada en
`docs/WB_006_RETIREMENT_MANIFEST.md`. El cambio Web de cultivo recibe
`crop_key`, es administrativo y cambia el único ciclo Core activo de forma
atómica; seleccionar el mismo cultivo es idempotente. SCADA muestra `desired_state`,
`reported_state` y disponibilidad por separado. Sus mutaciones Core generan
UUIDs y persisten commands o intenciones de dosing en estado `pending`; no
publican MQTT, no convierten ml a tiempo y no fabrican ACK ni aplicación física.
El control MQTT/números legacy queda aislado en el adapter de rollback. Mobile
ya está migrado; las rutas legacy quedan fuera del arranque normal y no deben
eliminarse hasta probar cero uso externo.
WB-007 tiene auditoría completa y un diseño **ACCEPTED** en
`docs/WB_007_MQTT_AUDIT.md` y `docs/WB_007_MQTT_DESIGN.md`. Propone MQTT v1
solo para intents backend→Edge y reserva receipts/evidencia durable al sync
HTTPS de HD-012. Los schemas/fixtures v1 están en `docs/mqtt/v1/`; la unidad
actual de `docs/WB_007_IMPLEMENTATION.md` añade intent+outbox atómico, worker y
publisher MQTT 3.1.1 con mTLS/PUBACK, deshabilitados por defecto. No interpretar
`sync_outbox.synced` como Edge/Arduino ACK. El subscriber Edge Paho y el harness
efímero TLS/ACL están implementados y validados localmente; broker institucional,
PKI/credenciales reales y deployment continúan pendientes o bajo HARD GATE.

HD-012 implementa localmente el contrato Sync v1, el endpoint batch
`POST /api/v1/sites/{site_key}/sync/events` y el feed
`GET /api/v1/sites/{site_key}/sync/commands` sobre Core v6. Mantener receipts por
evento, idempotencia por batch/event, proyección atómica, estados terminales sin
regresión y separación `sent != ACK`. El feed reutiliza envelopes MQTT v1,
requiere `HYDROBOX_CORE_DEVICE_KEY`, usa cursor firmado/scoped y nunca muta el
estado al leer. `nutrient.applied` usa `dosing_requests.command_uuid`; nunca
fabricar un command central sin parámetros físicos. El adapter HTTPS Edge y la
reconciliación cross-repo están implementados y validados localmente mediante
Laravel real + SQLite temporal; credenciales, rate limiting e infraestructura
desplegada continúan pendientes/gated.

HD-016 expone alertas Core v6 mediante listado paginado y ACK humano
idempotente. El actor Web usa su `api_uuid` portable (`api_user`), nunca un ID
numérico fingido de Core. ACK humano no resuelve el incidente ni equivale a
ACK físico; consultar `docs/HD_016_ALERTS_IMPLEMENTATION.md`.

Fase 23 congela la superficie Mobile implementada mediante
`docs/api/mobile_v1_operations.json`: 26 operaciones `/api/v1` validadas contra
OpenAPI, scopes, status y rutas Laravel. El espejo Mobile debe permanecer
byte-idéntico. Los fixtures Sync/MQTT copiados entre Web y Desktop también son
canónicos byte a byte; no reformatearlos aisladamente. La CI unificada vive en
Desktop y requiere acceso read-only a este repo privado, nunca un credential
versionado.

## Flujo autónomo y de recuperación de Codex

HydroBox utiliza dos archivos de instrucciones operativas a nivel del
workspace:

- `CODEX_AUTONOMOUS_MODE.md`
- `CODEX_RECOVERY_PROMPT.md`

Estos archivos se encuentran en la raíz del workspace de HydroBox,
fuera de los repositorios individuales.

### Modo autónomo

Para el trabajo normal de desarrollo, Codex debe seguir:

`CODEX_AUTONOMOUS_MODE.md`

Utilízalo cuando corresponda:

- continuar una fase ya definida del roadmap;
- implementar subfases normales;
- ejecutar pruebas;
- corregir bugs relacionados;
- crear commits locales;
- actualizar documentación de continuidad;
- avanzar automáticamente a la siguiente subfase definida.

El flujo esperado de ejecución es:

AUDIT
→ DESIGN
→ IMPLEMENT
→ TEST
→ VERIFY
→ REVIEW DIFF
→ COMMIT LOCAL
→ UPDATE CURRENT_STATE
→ CONTINUE

No detenerse entre subfases normales salvo que se alcance un HARD GATE.

### Modo de recuperación

Si la ejecución anterior pudo haber sido interrumpida por cualquiera de
las siguientes causas:

- límite de uso/tokens;
- cierre de la aplicación Codex;
- suspensión o apagado de la laptop;
- interrupción manual;
- timeout;
- comando bloqueado;
- pérdida de salida de terminal;
- ejecución incompleta de una herramienta;
- estado de ejecución incierto;

NO continuar basándose en memoria.

Primero leer:

`CODEX_RECOVERY_PROMPT.md`

y seguir completamente su procedimiento de recuperación.

El flujo esperado de recuperación es:

RECOVER
→ VERIFY REAL GIT/PROCESS STATE
→ CLASSIFY INTERRUPTED WORK
→ COMPLETE OR CLOSE THE SAFE UNIT
→ RUN NEEDED TESTS
→ UPDATE CURRENT_STATE
→ CONTINUE AUTONOMOUSLY

Git, el código, el estado de la base de datos y los archivos actuales
son la fuente de verdad.

No asumir que la última operación tuvo éxito o falló únicamente porque
la conversación anterior fue interrumpida.

### Regla de inicio de sesión

Al comenzar una sesión normal:

1. Leer este `AGENTS.md`.
2. Leer la documentación canónica de continuidad de HydroBox.
3. Revisar el estado Git.
4. Si existe evidencia de que la sesión anterior terminó normalmente,
   continuar utilizando `CODEX_AUTONOMOUS_MODE.md`.
5. Si existe evidencia o indicación del usuario de que la sesión
   anterior fue interrumpida, utilizar primero
   `CODEX_RECOVERY_PROMPT.md`.

### Atajos de lenguaje del usuario

Si el usuario dice algo equivalente a:

- "continúa HydroBox";
- "sigue con el proyecto";
- "continúa desde CURRENT_STATE";

utilizar el flujo autónomo normal.

Si el usuario dice algo equivalente a:

- "se acabaron los tokens";
- "se cortó Codex";
- "se apagó/suspendió la laptop";
- "reanuda donde quedó";
- "recupera la sesión anterior";

interpretarlo como una instrucción para utilizar:

`CODEX_RECOVERY_PROMPT.md`

antes de realizar cambios.

### Los HARD GATES siguen vigentes

Ni el modo autónomo ni el modo de recuperación sustituyen los
HARD GATES.

Codex debe detenerse para:

- publicación fuera del alcance/ramas de push ordinario ya autorizados;
- merge hacia ramas protegidas;
- deployment real;
- operaciones destructivas;
- secretos o credenciales reales;
- acciones sobre hardware físico;
- flasheo de Arduino;
- cambios arquitectónicos importantes;
- cambios incompatibles en contratos compartidos;
- decisiones de producto importantes que sigan sin resolverse.

La implementación local, pruebas, compilación, bases de datos
temporales aisladas, contenedores temporales de pruebas, documentación
y commits locales normalmente NO requieren aprobación del usuario,
salvo que otra restricción de seguridad lo exija.

### Preservación de contexto

No pedir al usuario que vuelva a explicar el contexto de HydroBox.

Recuperar el contexto del proyecto desde:

- `AGENTS.md`
- `docs/project/CURRENT_STATE.md`
- `docs/project/DECISIONS.md`
- `docs/project/ROADMAP.md`
- `docs/project/ARCHITECTURE.md`
- `docs/project/PROJECT_CONTEXT.md`
- `HYDROBOX_CODEX_MASTER_CONTEXT.md`

Actualizar `CURRENT_STATE.md` después de cada etapa significativa
completada y, cuando sea posible, antes de detener intencionalmente una
sesión larga de trabajo.
