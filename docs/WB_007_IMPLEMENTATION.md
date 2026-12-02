# WB-007 — Implementación local del transporte MQTT v1

Actualizado: **2026-09-08**

Estado: **LOCAL IMPLEMENTATION COMPLETE / DISABLED BY DEFAULT / DEPLOYMENT GATED**

Extensión preparada2026-10-25: el MISMO outbox/worker/puerto TLS soporta órdenes
v2 desde su precondición original Core v9. No reescribe v1 ni activa creadores
HTTP/SCADA. Edge prepara recepción/rechazo local durable en mismo inbox MQTT/HTTPS,
sin entregar v2 al ingreso físico v1. Ver [contrato de autoridad](sync/control-authority/v1/README.md).
No desplegar v2 ni habilitar WRITE local hasta completar admisión física/publicación de rechazos y
exclusión de bypass; broker/ACL/credenciales reales conservan sus gates.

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
- `PhpMqttV1Publisher` usa explícitamente MQTT 3.1.1, QoS 1 y retained=false;
  exige CA/cert/key por rutas absolutas, mTLS, verificación peer/hostname y
  espera a que la cola de salida quede vacía por PUBACK antes de retornar.
- `hydrobox:mqtt-v1-work --isolated` expone el worker operacional. `--once`
  procesa un lote; el modo deshabilitado termina sin abrir red.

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
HYDROBOX_MQTT_V1_HOST=<broker-host>
HYDROBOX_MQTT_V1_PORT=8883
HYDROBOX_MQTT_V1_CLIENT_ID=hydrobox-web-v1
HYDROBOX_MQTT_V1_CA_FILE=<absolute-ca-certificate-path>
HYDROBOX_MQTT_V1_CERT_FILE=<absolute-client-certificate-path>
HYDROBOX_MQTT_V1_KEY_FILE=<absolute-private-key-path>
HYDROBOX_MQTT_V1_CONNECT_TIMEOUT_SECONDS=5
HYDROBOX_MQTT_V1_SOCKET_TIMEOUT_SECONDS=5
HYDROBOX_MQTT_V1_PUBLISH_TIMEOUT_SECONDS=10
HYDROBOX_MQTT_V1_KEEPALIVE_SECONDS=30
```

`HYDROBOX_CORE_SITE_KEY` y `HYDROBOX_MQTT_V1_DEVICE_KEY` son obligatorios y se
validan fail-closed cuando `ENABLED=true`. `edge-main` es un ejemplo lógico, no
autoriza asumir identidad, certificado, host o hardware productivo.

El binding productivo y el comando existen, pero no hay broker institucional,
PKI ni deployment. Por tanto no debe activarse fuera del harness explícito. Los
certificados/keys de test son efímeros y nunca se versionan; credenciales reales
continúan bajo HARD GATE.

## Evidencia automatizada

- API: atomicidad intent+outbox, idempotencia, opt-in y configuración incompleta.
- Worker: bytes/UUID estables, PUBACK→sent, retry/backoff, lease recovery,
  expiry terminal, conflicto metadata/schema e inercia cuando está deshabilitado.
- Publisher: mTLS/hostname verification, QoS 1/no-retained, espera PUBACK,
  timeout estable y cleanup; comando aislable inerte cuando está deshabilitado.
- Contract: schema/golden fixtures y builders/validadores compartidos Web↔Edge.
- Harness cross-repo: el probe PHP real publica dos veces el golden `set-state`
  contra un broker MQTT 3.1.1 efímero sobre loopback. Edge Paho recibe y
  persiste los mismos bytes en SQLite antes del ACK manual; la segunda entrega
  confirma dedupe. También se rechazan identidad sin ACL, topic ajeno y cliente
  sin certificado.

Ejecución desde el repo coordinador Desktop:

```powershell
./scripts/verify-mqtt-v1-transport.ps1 -PythonPath <edge-python-3.10> -PhpPath <php-8.2-or-newer> -OpenSslPath <openssl>
```

El broker del harness implementa solo el subconjunto MQTT necesario para esta
prueba y no sustituye una validación futura con el broker elegido por Universidad.

## Siguiente unidad

Cerrar el checkpoint WB-007 y continuar con los schemas/receipts del sync HTTPS
HD-012. Selección de broker institucional, credenciales reales y deployment
siguen bajo HARD GATE.
