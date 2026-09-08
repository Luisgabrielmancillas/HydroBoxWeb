# WB-006 — Estado de implementación

Actualizado: 2026-09-07

Estado: **IN PROGRESS — READ SLICES AND CROP MANAGEMENT COMPLETE**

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

No se modificaron tablas, migrations, API legacy, SCADA, MQTT ni contratos
Mobile.

## Verificación

- slices Web focalizados de cultivos/landing: 6/6 tests, 40 assertions;
- suite Web: 126/126 tests, 1198 assertions;
- sintaxis: 244 archivos PHP;
- Pint focalizado: PASS;
- Composer/lock/plataforma: PASS;
- build Vite desde lock existente: PASS.

## Pendiente de WB-006

1. migrar SCADA de lectura mostrando desired/reported/availability;
2. sustituir mutaciones SCADA por commands/dosing v1 con WB-007;
3. retirar modelos, procedures y rutas legacy solo tras migrar Mobile y probar
   cero consumidores.
