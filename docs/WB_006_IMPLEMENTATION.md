# WB-006 — Estado de implementación

Actualizado: 2026-09-07

Estado: **IMPLEMENTATION COMPLETE / PUBLICATION PENDING — LEGACY RETIREMENT GATED**

## Implementado

- port `DashboardDataSource` inyectado en el controller;
- adapter Core basado en `CycleRepository`, `CatalogRepository` y
  `TelemetryRepository`, sin HTTP loopback;
- cultivo seleccionado derivado del ciclo activo por `crop_key`;
- última lectura y gráfica filtradas por el cultivo activo;
- mapping explícito de seis `sensor_key` hacia el shape de presentación actual;
- cero conservado como lectura y sensores ausentes representados con `null`;
- adapter legacy disponible solo con `HYDROBOX_WEB_DOMAIN_SOURCE=legacy`;
- fuente por defecto `core`; valores inválidos fallan cerrados y los errores
  Core no producen fallback automático.
- port `CropStatusDataSource` compartido por Comparación y Notificaciones;
- snapshot Core por `crop_key`/`event_uuid`, rangos con unidades canónicas y
  última lectura filtrada por cultivo activo;
- cálculo transicional de avisos conserva cero como dato, omite lecturas
  ausentes y no registra detalles internos de excepciones.
- port `HistoryDataSource` y adapters Core/legacy explícitos para Historial y
  PDF, sin HTTP loopback ni fallback silencioso;
- consultas Core por `crop_key`, ventana temporal UTC, orden estable y
  paginación determinista; la identidad compartida ya no depende de IDs
  numéricos legacy;
- agregación de gráficas conserva filtros y buckets existentes, diferencia cero
  de dato ausente y mantiene estados vacíos también en PDF;
- una única ruta de exportación conserva autenticación, usuario activo,
  verificación y la restricción `chat.desktop`.
- port `CropManagementDataSource` y adapters Core/legacy explícitos compartidos
  por Landing y Gestión de hortalizas;
- catálogo y rangos se presentan por `crop_key` y unidades canónicas, sin usar
  IDs legacy como identidad compartida ni publicar rangos históricos inventados;
- el cambio de cultivo exige administrador y una key habilitada; cierra el ciclo
  Core anterior e inicia uno nuevo en una transacción y con el mismo timestamp;
- seleccionar la key actualmente activa es idempotente y no crea otro ciclo;
- el polling del cultivo actual está autenticado y devuelve `crop_key` y
  `cycle_uuid`, no `id_hortaliza`.
- port `ScadaDataSource` con adapters Core/legacy explícitos para el snapshot de
  sensores y estados de actuadores;
- SCADA identifica actuadores por `actuator_key` y presenta por separado
  `desired_state`, `reported_state` y `availability_key`; `null` no se convierte
  en apagado ni un desired se presenta como reported;
- las lecturas periódicas de sensores reutilizan telemetría/rangos Core y
  preservan cero frente a dato ausente;
- port `ScadaControlGateway` con adapters Core/legacy seleccionados por la misma
  configuración explícita que las lecturas;
- toggles Core generan `command_uuid`, usan `actuator_key` y persisten
  `set_state` con expiry de cinco minutos; la respuesta HTTP 202 dice
  explícitamente que el command continúa `pending` y no equivale a envío o ACK;
- dosing Core genera `request_uuid`, usa `nutrient_key` y persiste la intención
  durable en ml. Web no calcula duración, no crea command físico ni
  `nutrient_application`; la calibración/correlación permanece en Edge;
- la UI no pinta `desired_state` como `reported_state`: refresca ambos estados y
  muestra feedback inline de aceptación pendiente o error;
- el adapter `legacy` encapsula temporalmente IDs numéricos, escritura de
  `registro_actuador` y MQTT sólo para rollback explícito.
- Gestión de usuarios obtiene el cultivo de su encabezado mediante
  `CropManagementDataSource`; ya no consulta `SeleccionHortalizas` directamente.

No se modificaron tablas, migrations, API Mobile legacy, transporte MQTT ni
contratos Mobile. La publicación MQTT existente no se eliminó: queda aislada y
solo accesible mediante rollback `legacy` hasta retirar consumidores antiguos.

## Verificación

- slice SCADA focalizado: 6/6 tests, 84 assertions;
- suite Web: 132/132 tests, 1285 assertions;
- sintaxis: 248 archivos PHP;
- Pint focalizado sobre 9 PHP: PASS;
- Composer/lock/plataforma: PASS;
- build Vite desde lock existente: PASS.

## Retiro diferido por dependencias

1. retirar modelos, procedures y rutas legacy solo tras migrar Mobile y probar
   cero consumidores.
2. mantener transporte, calibración y evidencia física bajo HD-012/WB-007; no
   promover una intención Web pendiente a ejecución confirmada.

La clasificación y las condiciones de retiro están en
`WB_006_RETIREMENT_MANIFEST.md`.
