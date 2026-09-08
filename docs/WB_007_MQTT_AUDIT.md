# WB-007 — Auditoría del transporte MQTT

Actualizado: **2026-09-08**

Estado: **AUDIT COMPLETE / DESIGN PENDING ACCEPTANCE**

## 1. Alcance y fuentes

Se contrastaron el publisher Web y el cliente Mobile legacy, Core v4,
`sync_outbox`, el port/fake `MessageBus` de Edge, el diseño de infraestructura
WB-005, la API v1 WB-002–WB-004 y los límites de HD-012. No se abrió un broker,
no se usaron credenciales, no se desplegó infraestructura y no se modificó el
contrato legacy.

## 2. Implementación observada

| Componente | Estado real | Contrato observado |
|---|---|---|
| Web `MqttActuatorsClient` | **LEGACY / ROLLBACK ONLY** | conexión MQTT 3 por publicación, QoS 1, topic `hydrobox/actuators/{alias}/set`, payload `on` o `dose_ml` |
| Web SCADA Core | **IMPLEMENTED** | persiste command o dosing request `pending`; no publica MQTT ni fabrica ACK |
| Mobile `HydroMqtt` | **LEGACY / ACTIVE** | MQTT 3 directo, QoS 1, no retained y los mismos topics/aliases físicos |
| Edge `MessageBus` | **IMPLEMENTED / SIMULATION ONLY** | port asíncrono y fake con publish/incoming/reconnect; no adapter MQTT real |
| Edge `CentralApi`/sync | **IMPLEMENTED / SIMULATION ONLY** | batch/outbox y command feed contra fake, no HTTPS real |
| Core `sync_outbox` | **IMPLEMENTED INFRASTRUCTURE** | outbox transaccional genérica sin productor/worker MQTT ni catálogo de eventos aceptado |
| Infraestructura universidad | **DESIGN ONLY / GATED** | MQTTS 8883, identidad y ACL por dispositivo; broker/runtime/PKI no provisionados |

La dependencia instalada `php-mqtt/client` v2.3.0 soporta TLS, validación de
peer/hostname, certificados de cliente, QoS y sesiones persistentes. El código
legacy no configura esos controles. Además, para mensajes QoS 1 entrantes la
librería emite PUBACK antes de invocar el callback de aplicación; por ello no
puede considerarse que PUBACK pruebe persistencia Core del evento recibido.

## 3. Riesgos confirmados

1. No existen versión, UUID de mensaje, expiry, correlation/causation ni
   validación estricta del payload legacy.
2. Los aliases `pump`, `light`, `doser_a/b/c` no son keys canónicas y no se
   pueden promover al contrato objetivo.
3. Web oculta el error de publicación; Mobile actualiza la UI por intención
   local. Ninguno demuestra recepción Edge ni ejecución física.
4. Web abre una conexión limpia y efímera por comando. No existe worker durable,
   claim/retry, sesión estable ni reconciliación tras crash.
5. Persistir Core y encolar en la tabla `jobs` Web serían dos commits distintos;
   existe una ventana de pérdida entre ambos.
6. `sync_outbox` puede compartir la transacción Core, pero todavía no tiene
   productor, catálogo MQTT, lease/worker ni semántica de receipt aprobada.
7. Core v4 está ligado a un solo `site_key`, pero un command no contiene el
   `device_key` Edge destino. El mapping sitio→Edge debe ser configuración
   explícita y fail-closed hasta diseñar multi-sitio.
8. No hay adapter MQTT Edge, consumer servidor, ACL verificable, PKI, rotación,
   revocación, métricas ni pruebas de broker caído/reconnect.
9. Una posible credencial MQTT está versionada en
   `Mobile/app/src/main/java/com/hydrobox/app/MainActivity.kt`; requiere
   rotación/sanitización en la fase Mobile correspondiente. Su valor no se
   reproduce aquí.
10. Los tres stores (`sync_outbox` Core, outbox SQLite Edge e idempotencia API)
    no son intercambiables ni deben fusionarse por conveniencia.

## 4. Restricciones derivadas

- Solo API/backend y Edge participan en MQTT objetivo; Desktop/Web UI/Mobile
  crean intents por API.
- MQTT es transporte, nunca source of truth.
- Todo command es no-retained, expirable e idempotente por UUID.
- PUBACK del broker solo acredita aceptación de transporte; no es Edge ACK ni
  Arduino ACK.
- Edge persiste y valida antes de ejecutar. Solo evidencia física válida puede
  actualizar ACK/reported state.
- TLS verifica CA y hostname; producción exige identidad por dispositivo y ACL
  mínima. No hay fallback automático a plaintext.
- El transporte nuevo debe ser aditivo. El legacy no se retira hasta migrar
  Mobile y demostrar cero consumidores.

## 5. Gap de durabilidad y decisión de diseño

Publicar dentro del request HTTP es insuficiente: una caída antes o después del
publish puede perder o duplicar el intento. El patrón seguro es crear en una
misma transacción Core el recurso y un evento `sync_outbox`, y hacer que un
worker lo publique posteriormente. Un crash puede duplicar un publish, por lo
que Edge debe deduplicar por UUID y rechazar el mismo UUID con otro payload.

Para el camino Edge→servidor, usar el callback QoS 1 de la librería PHP como
frontera durable dejaría una ventana PUBACK→commit. La propuesta separa por ello:

- MQTT v1: entrega rápida de intents servidor→Edge;
- HTTPS sync HD-012: receipts, telemetría, reported state, health durable y
  catch-up/reconciliación.

Esto preserva una sola semántica de evidencia y evita adelantar los payloads
sync que pertenecen a HD-012.

## 6. Resultado de auditoría

WB-007 puede avanzar a diseño contractual, fakes y pruebas de contrato. Antes
de implementar topics/payloads compartidos o adapters productivos debe aprobarse
el paquete propuesto en `WB_007_MQTT_DESIGN.md`. Broker real, PKI, secretos,
deployment y retirada legacy permanecen gated.
