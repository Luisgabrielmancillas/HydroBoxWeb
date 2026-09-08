# WB-007 — Diseño del transporte MQTT v1

Actualizado: **2026-09-08**

Estado: **ACCEPTED / IMPLEMENTATION IN PROGRESS**

Este documento define el contrato aditivo backend→Edge aceptado por el usuario
el **2026-09-08**. Sus schemas/fixtures ya están implementados; todavía no
reemplaza MQTT legacy ni autoriza broker, credenciales o deployment.

## 1. Decisión propuesta

Usar MQTT 3.1.1 sobre TLS como fast path durable de intents desde el backend
hacia un Edge específico. Edge→servidor usa el batch HTTPS/cursor de HD-012 para
receipts y hechos durables. Ambos caminos comparten UUIDs y semántica, pero no
confunden PUBACK con persistencia Edge ni evidencia Arduino.

Razones:

- `php-mqtt/client` y HiveMQ actuales soportan MQTT 3.1.1, pero el consumidor
  PHP confirma QoS 1 antes del callback;
- Core ya tiene una outbox transaccional y Edge un inbox/outbox SQLite;
- MQTT ofrece baja latencia y sesión offline; HTTPS ofrece receipts parciales,
  backfill y una frontera durable ya diseñada por WB-002/HD-012;
- no se introduce una segunda autoridad ni se exige MQTT 5 para expiry.

## 2. Namespaces y matriz publisher/subscriber

Raíz propuesta:

```text
hydrobox/v1/sites/{site_key}/devices/{device_key}
```

`site_key` y `device_key` usan `^[a-z][a-z0-9_-]{2,63}$`. La identidad TLS/ACL
debe autorizar ambos valores; no basta confiar en el texto del topic/payload.

| Topic exacto | Publisher | Subscriber | QoS | Retained |
|---|---|---|---:|---:|
| `.../commands` | backend service principal | Edge dueño del device | 1 | false |
| `.../dosing-requests` | backend service principal | Edge dueño del device | 1 | false |

No se definen topics v1 para telemetría, ACK, STATE, health o Automation en este
bloque. Esos hechos viajan por sync HTTPS HD-012; añadirlos después es aditivo y
exige schema versionado. Los topics legacy continúan aislados bajo su rollback.

## 3. Envelope común

Todos los mensajes son JSON UTF-8, objeto raíz cerrado y máximo **64 KiB**.
Campos desconocidos se rechazan para v1.

```json
{
  "schema": "hydrobox.command-request.v1",
  "message_id": "00000000-0000-4000-8000-000000000000",
  "site_key": "university-lab",
  "device_key": "edge-main",
  "source_key": "api",
  "occurred_at": "2026-09-08T00:00:00.000000Z",
  "correlation_id": "00000000-0000-4000-8000-000000000000",
  "causation_id": null,
  "expires_at": "2026-09-08T00:05:00.000000Z",
  "payload": {}
}
```

Reglas:

- UUID RFC 4122 en minúsculas; retries reutilizan topic, bytes y `message_id`;
- RFC 3339 UTC terminado en `Z`, máximo microsegundos;
- `site_key`/`device_key` coinciden exactamente con el topic y la identidad;
- `source_key` para este publisher es `api`;
- `expires_at` es obligatorio y posterior a `occurred_at`;
- `correlation_id` identifica el intent de dominio; para v1 coincide con
  `command_uuid` o `request_uuid`;
- mismo UUID + mismo payload es duplicate idempotente; mismo UUID + payload
  semánticamente distinto es conflicto observable y nunca se ejecuta;
- secretos, tokens, nombres de host y datos internos de DB están prohibidos.

## 4. Payload command request

`schema = hydrobox.command-request.v1` y
`message_id = correlation_id = command_uuid`.

```json
{
  "command_uuid": "00000000-0000-4000-8000-000000000000",
  "actuator_key": "water_pump",
  "command_key": "set_state",
  "target_state": 1,
  "duration_ms": null,
  "requested_at": "2026-09-08T00:00:00.000000Z"
}
```

Invariantes:

- `actuator_key` pertenece al catálogo canónico;
- `set_state`: `target_state` es 0/1 y `duration_ms` es null;
- `run_for`: `duration_ms` es entero positivo acotado por policy Edge y
  `target_state` es null;
- Edge valida expiry y persiste inbox antes de aceptar el handoff físico;
- recibir/publicar no cambia reported state ni crea ACK Arduino.

## 5. Payload dosing request

`schema = hydrobox.dosing-request.v1` y
`message_id = correlation_id = request_uuid`.

```json
{
  "request_uuid": "00000000-0000-4000-8000-000000000000",
  "nutrient_key": "flora_grow",
  "actuator_key": "flora_grow_pump",
  "amount_ml": "10.000",
  "requested_at": "2026-09-08T00:00:00.000000Z"
}
```

`amount_ml` es string decimal canónico con 1–3 decimales para evitar diferencias
binarias entre PHP/Python. Edge verifica la relación nutriente↔actuador, aplica
calibración local y crea/correlaciona después el command físico. El mensaje no
contiene ms/ml, pin, puerto ni alias.

## 6. Durabilidad y lifecycle

### Backend

1. En la misma transacción Core, crear command/dosing request y una fila
   `sync_outbox` con payload v1.
2. Un worker singleton reclama solo eventos MQTT vencidos elegibles, incrementa
   attempt y publica QoS 1 sin retained.
3. PUBACK permite marcar la fila outbox `synced` y, para commands, Core `sent`.
   No permite `acknowledged`, `completed` ni reported state.
4. Timeout/desconexión conserva/reprograma el evento con backoff+jitter. Crash
   después de publish y antes de commit produce duplicate seguro.
5. Expiry terminal evita publicar intents vencidos; el recurso de dominio pasa
   a `expired` mediante compare-and-set válido.

`sync_outbox.synced` significa únicamente que el broker aceptó el mensaje. La
documentación y métricas deben llamarlo `transport accepted`, nunca Edge ACK.

### Edge

1. Mantiene client ID estable y sesión persistente (`clean_session=false`).
2. Suscribe ambos topics QoS 1 antes de declararse listo.
3. Valida topic, tamaño, JSON/schema, keys, UUID, timestamps y expiry.
4. Persiste inbox/hash semántico antes de enviar al coordinador físico.
5. Duplicate idéntico devuelve el resultado durable conocido; conflicto se
   rechaza y alerta.
6. Los resultados/STATE/telemetría se encolan en SQLite y se sincronizan por
   HD-012. Reconnect o reboot no reejecuta un intent ambiguo.

El feed HTTPS de commands de HD-012 es catch-up para gaps de sesión/provisión;
MQTT y feed convergen sobre el mismo inbox UUID. Leer cualquiera no es ACK.

## 7. TLS, identidad y ACL

- Producción: puerto 8883, TLS obligatorio, CA y hostname verificados,
  certificados de cliente por servicio/dispositivo; self-signed e
  `insecure=true` rechazados.
- Backend usa una identidad de servicio separada; cada Edge usa una identidad
  revocable única ligada a `site_key`/`device_key`.
- Secretos y private keys se montan fuera de Git, con permisos mínimos. Logs
  solo contienen fingerprint/subject no sensible cuando operaciones lo apruebe.
- Bootstrap, emisión y rotación concreta siguen en la fase de seguridad del
  servidor; WB-007 prueba interfaces con certificados efímeros.

ACL mínima conceptual:

| Principal | Publish | Subscribe |
|---|---|---|
| backend publisher | `hydrobox/v1/sites/+/devices/+/commands` y `/dosing-requests` | ninguno |
| Edge `{site}/{device}` | ninguno en WB-007 | exactamente sus dos topics |

No hay wildcard global para Edge, identidad compartida, anonymous ni permiso
de publicar sobre el namespace de otro sitio/dispositivo.

## 8. Conexión, retry y límites

- keepalive inicial: 30 s; conexión y publish con timeouts explícitos;
- backoff exponencial con jitter, 250 ms inicial y 30 s máximo en DEV;
- no loop tight ni reconnect recursivo/`GlobalScope`;
- máximo 100 mensajes por claim y una publicación activa por fila;
- máximo de attempts no convierte un intent en ejecutado: alerta/dead-letter
  operacional y reconciliación manual conservan la evidencia;
- orden solo por outbox local. No se promete orden global entre aggregates;
  UUID, versión/estado y expiry resuelven duplicates/reorder.

Los valores productivos finales de timeouts, límites y dead-letter se afinan
con operación; sus rangos/configuración deben ser validados y fail-closed.

## 9. Observabilidad sin secretos

Logs estructurados y métricas incluyen: `message_id`, `correlation_id`,
`site_key`, `device_key`, schema, attempt, resultado, latencia y código estable.
Nunca incluyen payload completo, password, private key, token o DSN.

Códigos mínimos:

```text
mqtt.config_invalid
mqtt.tls_failed
mqtt.auth_denied
mqtt.acl_denied
mqtt.broker_unavailable
mqtt.publish_timeout
mqtt.payload_invalid
mqtt.payload_conflict
mqtt.message_expired
mqtt.outbox_stalled
```

Métricas mínimas: connect/reconnect, publish/PUBACK/failure, retries,
outbox depth/oldest age, expired, duplicates/conflicts y Edge inbox latency.

## 10. Rollout y rollback

1. Aprobar contrato y registrar ADR.
2. Añadir schemas/examples y contract tests sin activar transporte.
3. Implementar productor/outbox worker Web y adapter/subscriber Edge con fakes.
4. Probar broker efímero TLS/ACL: happy path, duplicate, reorder, expiry,
   reconnect, credencial revocada, ACL denied, broker caído y crash windows.
5. Integrar HD-012 para receipts/catch-up; validar end-to-end sin hardware.
6. Activar solo por configuración explícita en staging. `disabled` es default y
   una configuración incompleta falla cerrada.
7. Migrar Mobile a API v1 y medir cero consumo antes de retirar legacy.

Rollback desactiva el publisher v1 y conserva intents/outbox para reintento; no
borra filas ni reactiva automáticamente MQTT legacy.

## 11. Criterios de aceptación de implementación

- schemas/topic builder/validators compartidos tienen golden fixtures
  cross-runtime;
- Core intent + outbox son atómicos y retries conservan el mismo UUID;
- PUBACK solo produce `sent`/transport accepted;
- Edge persiste antes de ejecutar y deduplica tras restart;
- expiry, payload conflict, reorder, reconnect y broker failure están probados;
- TLS/hostname/client cert/ACL se prueban con material efímero, nunca secretos;
- logs/errores no filtran payloads o credenciales;
- suites Web, Edge y harness contractual pasan; legacy permanece caracterizado;
- no se reporta deployment ni validación física.

## 12. Hard gate resuelto

El usuario aceptó este diseño el **2026-09-08**. Topics/payloads v1 quedan
congelados en `docs/mqtt/v1/` y en el bundle canónico del coordinador Desktop.
La implementación continúa por commits separados Web y Desktop/Edge. Cualquier
cambio incompatible posterior requiere `v2` y coordinación cross-repo.
