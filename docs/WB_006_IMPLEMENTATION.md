# WB-006 — Estado de implementación

Actualizado: 2026-09-07

Estado: **IN PROGRESS — DASHBOARD AND CROP STATUS READ SLICES COMPLETE**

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

No se modificaron tablas, migrations, API legacy, SCADA, MQTT ni contratos
Mobile.

## Verificación

- slices Web focalizados: 10/10 tests, 52 assertions;
- suite Web: 113/113 tests, 1108 assertions;
- sintaxis: 231 archivos PHP;
- Pint focalizado: PASS;
- Composer/lock/plataforma: PASS;
- build Vite desde lock existente: PASS.

## Pendiente de WB-006

1. migrar Historial/PDF preservando filtros, UTC, paginación y estados vacíos;
2. diseñar/implementar catálogo y cambio de ciclo sin equiparar el flag legacy
   con un ciclo Core;
3. migrar SCADA de lectura mostrando desired/reported/availability;
4. sustituir mutaciones SCADA por commands/dosing v1 con WB-007;
5. retirar modelos, procedures y rutas legacy solo tras migrar Mobile y probar
   cero consumidores.
