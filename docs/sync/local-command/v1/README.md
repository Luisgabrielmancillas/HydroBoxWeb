# Registro de órdenes locales v1 — contrato preparado, no endpoint activo

2026-10-24. Continuación autorizada de Desktop #27/DEC-088/091: preparar el
registro de hechos nacidos en Edge conservando autor/UUID y sin replay. No
habilita control offline, hardware, servicios ni migraciones reales.

## Operación y autoridad

Diseño: `POST /api/v1/sites/{site_key}/sync/local-commands`, una intención por
petición, hasta4096 bytes. `Idempotency-Key` debe ser el `command_uuid` original.
Misma API Laravel; principal de servicio Edge, sitio/dispositivo vinculados por
servidor y scope `sync:write`. Una sesión humana API no sustituye ese principal.
La ruta **no se registra** en esta unidad; OpenAPI la marca `CONTRACT_ONLY`.

El JSON Schema compartido define request y receipt; los validadores PHP/Python
son puros, sin persistencia, HTTP, autenticación efectiva ni despacho. Validar
un DTO no verifica permisos ni demuestra que el hardware lo haya ejecutado.
Los esquemas/fixtures son espejo byte-idéntico con Desktop/protocol/local-command/v1.
Sync v1 y MQTT v1 previos no cambian ni admiten un nuevo tipo de evento por esto.

## Contenido mínimo y reglas de interpretación

- Intención: UUID original, dispositivo, actuador, `set_state`/estado0–1, UTC
  `admitted_at` canónica con3 decimales, TTL físico100–60000ms y sesión física
  (boot_id16hex, edge_session UUID, uptime uint32, incluido wrap).
- Primer alcance: `water_pump`, `led_lamp`, `fan`. Sin dosing, calibración,
  run_for, all_off, calendario o scripts. No se habilitan por analogía.
- Actor local: `kind=local_recovery`, principal_uuid y generación UUID; identifica
  el acceso admitido en Edge, **no una cuenta API/Core**. No password/hash/token,
  ID numérico, nombre/correo o rol central. Una rotación posterior no reescribe
  la atribución original de una orden ya admitida.
- Regla: `kind=smart_rule`, UUID/versión de regla y clave de evidencia original
  acotada ASCII160. No reconstruirla desde la fila mutable del último actuador.
  Registrar historia no reactiva una regla borrada/pausada ni aplica su versión
  al catálogo. Ambos actores son hechos atestados por el dispositivo autorizado;
  el backend no verifica la contraseña local ni presta privilegios a ese actor.
- Exactitud: sin campos adicionales ni coerción de bool/string/float a entero.
  JSON Schema integer es una restricción estructural; el contrato de wire exige
  tokens enteros, sin fracción (también rechazar1.0 en PHP/Python). UUIDs canónicos
  RFC4122 v1–5 minúsculos; calendario UTC válido, sin normalizar fechas inválidas.

## Idempotencia y recibo (no ACK físico)

SHA-256 del JSON de la intención completa: claves ordenadas recursivamente,
sin espacios, sin escape de barras, ASCII (todos los valores admitidos son ASCII)
y números enteros. No incluye sitio, token ni header: la comparación de identidad
de sitio/dispositivo autenticados es **adicional** a la igualdad de hash/cuerpo.
Los fixtures congelan dos digests compartidos entre lenguajes. Cambiar incluso la
generación del actor o la sesión física produce otra intención, no un retry.

Respuesta estándar `data/meta`; `data` tiene solo command_uuid, intent_hash,
registered_at UTC y status `registered` (201) o `duplicate` (200). UUID/hash deben
coincidir con el intento local; duplicado conserva registered_at original. No
aceptar `accepted`, `sent`, `acknowledged`, `rejected` ni un campo error en ese
recibo exitoso. HTTP409/422 son problema, no éxito ni permiso para exportar.
Mismo UUID con otro cuerpo/actor/dispositivo/sitio, o colisión con una orden
central, debe fallar409 sin apropiarse ni modificar la orden existente.

Una respuesta perdida repite el registro original, no el COMMAND físico. El
primer registro conserva la ventana automática30d; no amplía Sync actual ni
retima evidencias. Duplicados exitosos se buscan antes de comprobar edad, después
de autenticar/autorizar: una respuesta perdida no invalida un registro existente.
Validadores puros solo verifican forma/fecha, no aplican ventana según reloj ni
autorización actual. No prometen reconciliar evidencia ilimitadamente antigua.

## Persistencia e integración todavía pendientes

Actualización2026-10-24: SQL Core v8 y guardas de no despacho preparados en el
checkpoint siguiente, sin migración real ni endpoint. Ver [STORAGE.md](STORAGE.md)
para dependencia de despliegue, límites de las constraints y pruebas. El texto
siguiente conserva la integración pendiente, no implica una ruta activa.

Antes del primer I/O, el mismo owner Edge deberá guardar intención y proveniencia
inmutables en la transacción de admisión. No otro SQLite/lector/coordinador. La
fila smart_rule_intents por actuador no sustituye ese registro por comando.
Las filas antiguas sin proveniencia demostrable no se rellenan inventando actor.

Core necesitará evolución aditiva (fresh y upgrade desde v7 en MariaDB temporal)
para origen local, cuerpo canónico/hash y recibo, atómicos con la orden histórica.
Estado pending si no hay evidencia, sin fingir envío/ACK/fallo para esconderla.
El registro no añade outbox MQTT ni cambia desired_state. Debe excluirse por
origen de feeds/publicadores, incluso si queda pending/sent y no ha vencido.
Revisar también ControlRepository/createCommand y la entrada Core transicional
Desktop ActuatorRepository/list_pending_commands (hoy sin caller de producción):
no dejar una futura vía de ejecución accidental ni alias por coincidencia UUID.
No filtrar la historia del usuario como si fuese una cola para ejecutar.

Solo tras recibo exitoso persistido Edge libera resultados dependientes a Sync
v1, con los UUIDs originales; telemetría y otras órdenes siguen drenando. Un
rechazo visible no borra evidencia ni dispara loops de reenvío/UUID nuevo. Los
401/403 requieren intervención de autoridad, nunca fallback humano; 409/422
quedan en conflicto;429/errores transitorios reutilizarán el backoff existente.

Este contrato no resuelve arbitraje de órdenes remotas antiguas frente a control
local reciente, cámara/calendarios ni aceptación HIL. La próxima unidad será el
schema aditivo y sus invariantes de no despacho en DB temporal, antes del endpoint
y consumidor; nada de esto autoriza escrituras de control desde la UI todavía.
