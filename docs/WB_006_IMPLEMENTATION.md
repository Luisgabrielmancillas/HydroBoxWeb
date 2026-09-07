# WB-006 — Estado de implementación

Actualizado: 2026-09-07

Estado: **IN PROGRESS — DASHBOARD READ SLICE COMPLETE**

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

No se modificaron tablas, migrations, API legacy, SCADA, MQTT ni contratos
Mobile.

## Verificación

- slice Dashboard: 5/5 tests, 20 assertions;
- suite Web: 108/108 tests, 1076 assertions;
- sintaxis: 227 archivos PHP;
- Pint focalizado: PASS;
- Composer/lock/plataforma: PASS;
- build Vite desde lock existente: PASS.

## Pendiente de WB-006

1. migrar Comparación y lecturas para notificaciones sin adelantar Rule Engine;
2. migrar Historial/PDF preservando filtros, UTC, paginación y estados vacíos;
3. diseñar/implementar catálogo y cambio de ciclo sin equiparar el flag legacy
   con un ciclo Core;
4. migrar SCADA de lectura mostrando desired/reported/availability;
5. sustituir mutaciones SCADA por commands/dosing v1 con WB-007;
6. retirar modelos, procedures y rutas legacy solo tras migrar Mobile y probar
   cero consumidores.
