# WB-007 — Implementación local del transporte MQTT v1

Actualizado: **2026-09-08**

Estado: **IN PROGRESS / DISABLED BY DEFAULT**

## Unidad implementada

- `MqttIntentOutbox` crea el envelope v1 y la fila `sync_outbox` dentro de la
  misma transacción Core que el command o dosing request.
- `MqttOutboxRepository` reclama filas con lease recuperable, conserva los bytes
  originales, incrementa attempts y aplica transiciones compare-and-set.
- `MqttOutboxWorker` valida contrato y metadata, rechaza conflictos/expiry,
  aplica backoff con jitter y publica mediante el port `MqttV1Publisher`.
- El port solo puede retornar cuando exista aceptación QoS 1/PUBACK. Ese retorno
  marca `sync_outbox.synced` y un command `sent`; nunca `acknowledged`, reported
  state, dosing completado ni `nutrient_application`.
- Dosing permanece `pending` hasta que Edge calibre, correlacione un command y
  HD-012 sincronice evidencia real.

Los errores terminales de contrato permanecen en `sync_outbox.status_key=error`
con `next_attempt_at` terminal y un código estable. No se borran filas. Un claim
abandonado se recupera después del lease y reutiliza topic, payload y UUID.

## Activación y configuración

El transporte es opt-in:

```dotenv
HYDROBOX_MQTT_V1_ENABLED=false
HYDROBOX_MQTT_V1_DEVICE_KEY=edge-main
HYDROBOX_MQTT_V1_BATCH_SIZE=100
HYDROBOX_MQTT_V1_CLAIM_LEASE_SECONDS=30
HYDROBOX_MQTT_V1_RETRY_INITIAL_MS=250
HYDROBOX_MQTT_V1_RETRY_MAX_MS=30000
```

`HYDROBOX_CORE_SITE_KEY` y `HYDROBOX_MQTT_V1_DEVICE_KEY` son obligatorios y se
validan fail-closed cuando `ENABLED=true`. `edge-main` es un ejemplo lógico, no
autoriza asumir identidad, certificado, host o hardware productivo.

No existe todavía binding/adaptador productivo para `MqttV1Publisher`, comando
operacional, broker v1, PKI ni deployment. Por tanto no debe activarse fuera de
un harness explícito hasta cerrar las siguientes unidades.

## Evidencia automatizada

- API: atomicidad intent+outbox, idempotencia, opt-in y configuración incompleta.
- Worker: bytes/UUID estables, PUBACK→sent, retry/backoff, lease recovery,
  expiry terminal, conflicto metadata/schema e inercia cuando está deshabilitado.
- Contract: schema/golden fixtures y builders/validadores compartidos Web↔Edge.

## Siguiente unidad

Implementar subscriber/inbox idempotente Edge con fakes, persistencia previa al
handoff físico y rechazo de duplicates conflictivos/expiry. Después se añadirá
el adapter MQTT productivo y el harness de broker efímero TLS/ACL; credenciales
reales y deployment siguen bajo HARD GATE.
