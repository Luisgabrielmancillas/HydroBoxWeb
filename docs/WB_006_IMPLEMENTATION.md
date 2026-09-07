# WB-006 — Estado de implementación

Actualizado: 2026-09-07

Estado: **IN PROGRESS — DASHBOARD, CROP STATUS AND HISTORY READ SLICES COMPLETE**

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

No se modificaron tablas, migrations, API legacy, SCADA, MQTT ni contratos
Mobile.

## Verificación

- slices Web focalizados: 18/18 tests, 103 assertions;
- suite Web: 121/121 tests, 1159 assertions;
- sintaxis: 240 archivos PHP;
- Pint focalizado: PASS;
- Composer/lock/plataforma: PASS;
- build Vite desde lock existente: PASS.

## Pendiente de WB-006

1. diseñar/implementar catálogo y cambio de ciclo sin equiparar el flag legacy
   con un ciclo Core;
2. migrar SCADA de lectura mostrando desired/reported/availability;
3. sustituir mutaciones SCADA por commands/dosing v1 con WB-007;
4. retirar modelos, procedures y rutas legacy solo tras migrar Mobile y probar
   cero consumidores.
