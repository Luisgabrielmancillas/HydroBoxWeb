# WB-004 — commands, dosing y Automation

## Seguimiento aditivo2026-10-20 — historial humano Automation

El GET existente `automation-executions` admite `rule_uuid` opcional, aplicado
antes de paginar, y `projection=history` explícito. Sin proyección conserva
exactamente los campos lean anteriores; no cambia el manifest Mobile ni sus
fixtures. No endpoint/backend ni migración DB nuevos: la acción procede del
snapshot ya almacenado en `automation_executions`, nunca de la regla editable.
Incluye set_state (OFF=0), run_for en segundos y nutrient_dose en ml originales;
las keys se obtienen de los IDs de la ejecución, incluso con catálogo inactivo.
No hay nombre/versión históricos almacenados: no inventarlos desde el presente.

Conserva scopes/sitio/rol de lectura. Regla conocida sin ejecuciones devuelve
200 vacío; desconocida404; soft-deleted conserva historial. Los cursores nuevos
filtrados/history ligan recurso, sitio Core, regla y proyección; cambiar consulta
requiere empezar sin cursor. Cursores lean globales anteriores intactos.
`dispatched`/command_uuid no son ACK físico, ni este GET ejecuta calendarios.

Verificación local:11 AutomationApiTest/87 aserciones; suite backend completa
262/2736 aserciones PASS, SQLite solo en memoria. OpenAPI actualizado;
publicación/CI propia de esta ampliación pendientes. El estado/fechas siguientes
describen el corte histórico original WB-004, no este seguimiento.

## Corte original WB-004

Actualizado: **2026-09-06**

Estado: **IMPLEMENTADO LOCALMENTE / PENDIENTE DE PUBLICACIÓN Y CIERRE DE ISSUE**

## Resultado

La API v1 incorpora doce operaciones aditivas sin retirar `/api/*` legacy:

- listar, crear y consultar commands;
- crear y consultar intenciones manuales de dosificación;
- listar aplicaciones de nutrientes físicamente confirmadas;
- listar, crear, consultar, actualizar y eliminar lógicamente Automation;
- listar ejecuciones de Automation.

Commands se registran en Core como `pending`; persistirlos no equivale a
`sent`, ACK ni estado reportado. `set_state` actualiza solo `desired_state`.
No existe publicación MQTT en este bloque.

## Decisión de dosing

`DEC-053` acepta una intención durable propia expresada en ml. Core v4 agrega
`dosing_requests`; Web no conoce calibración, no convierte ml a milisegundos y
no crea `actuator_commands` ni `nutrient_applications` al aceptar la solicitud.

Edge/HD-012 deberán aplicar calibración por sitio y correlacionar posteriormente
la intención con un command. Solo evidencia física real permite enlazar una
aplicación y marcarla `completed`.

## Concurrencia y seguridad

- Creaciones requieren `Idempotency-Key` UUID y conservan respuesta/hash por
  principal, sitio y operación.
- UUID repetido con otra intención responde 409.
- Automation inicia deshabilitada y usa `version` entera con ETag fuerte.
- PATCH/DELETE exigen `If-Match`; una versión obsoleta responde 412.
- IDs Web no se copian a FKs numéricas de usuarios Core.
- La conexión continúa ligada fail-closed a un único
  `HYDROBOX_CORE_SITE_KEY`; Core v4 todavía no es multi-sitio.

## Evolución Core v4

Migration 004 agrega:

- `automation_rules.version` con inicio en 1;
- `dosing_requests` y su lifecycle validado por constraints;
- `nutrient_applications.evidence_basis` opcional para no inventar la calidad
  de evidencia de filas transicionales.

El lifecycle durable de dosing es `pending`, `command_created`, `completed`,
`failed` o `expired`. `completed` exige correlación tanto con command como con
aplicación.

## Verificación

- Web: **99/99 Pest**, **1024 assertions**.
- Las suites focalizadas WB-004 y de contrato OpenAPI pasan completas.
- Core: fresh install v4, esquema, **25/25 SQL**, cleanup y upgrades
  v2→v3 y v3→v4 aislados.
- Desktop: **99/99 Python** contra una MariaDB temporal Core v4.
- Sintaxis PHP focalizada: correcta.

## Límites pendientes

- No se ejecutó migration 004 sobre una DB persistente.
- No existen MQTT productivo, calibración Edge, ACK real ni hardware físico.
- ACK tardío, retry de transporte y consumo del command feed pertenecen a
  HD-012/WB-007; este bloque prueba expiry de entrada y evita crear evidencia.
- Auth token/refresh completo, rate limiting y deployment siguen pendientes.
