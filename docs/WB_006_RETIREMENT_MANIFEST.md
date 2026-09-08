# WB-006 — Manifiesto de retiro legacy

Actualizado: 2026-09-07

Estado: **AUDITED — REMOVAL PARTIALLY GATED**

Este manifiesto clasifica dependencias; no demuestra por sí solo ausencia de
consumidores externos y no autoriza retirar contratos Mobile.

## Fuente Core predeterminada

Con `HYDROBOX_WEB_DOMAIN_SOURCE=core`, estas superficies Web ya dependen de
ports/adapters Core y no consultan directamente el esquema hidropónico legacy:

- Landing y Gestión de hortalizas: `CropManagementDataSource`;
- Dashboard: `DashboardDataSource`;
- Comparación y Notificaciones: `CropStatusDataSource`;
- Historial/PDF: `HistoryDataSource`;
- SCADA lectura: `ScadaDataSource`;
- SCADA commands/dosing: `ScadaControlGateway`;
- encabezado de Gestión de usuarios: `CropManagementDataSource`.

Los usuarios, autenticación y Chatify conservan sus tablas Laravel actuales;
no se clasifican como esquema hidropónico legacy dentro de WB-006.

## Rollback Web que permanece intencionalmente

Los adapters `Legacy*DataSource` y `LegacyScadaControlGateway` siguen
alcanzables únicamente al configurar explícitamente
`HYDROBOX_WEB_DOMAIN_SOURCE=legacy`. No existe fallback automático. Este modo
todavía requiere modelos/tablas legacy y, para SCADA, `MqttActuatorsClient`.

No se retirará este rollback hasta definir ventana de reversión, comprobar que
Core opera en el entorno objetivo y retirar también el consumidor Mobile.

## Contratos Mobile confirmados por código

`../Mobile/app/src/main/.../HydroApi.kt` consume hoy:

| Ruta Web legacy | Consumidor Mobile actual | Estado |
|---|---|---|
| `POST /api/login` | login de `AuthRepository` | **KEEP / MIGRATION REQUIRED** |
| `GET /api/hortaliza/actual` | Gestión de cultivo | **KEEP / MIGRATION REQUIRED** |
| `POST /api/hortaliza/cambiar` | Gestión de cultivo | **KEEP / MIGRATION REQUIRED** |
| `GET /api/registro-mediciones` | Resumen/Historial | **KEEP / MIGRATION REQUIRED** |
| `GET /api/sensores` | Sensores | **KEEP / MIGRATION REQUIRED** |

`Mobile/.../HydroMqtt.kt` y `ActuatorsScreen.kt` además publican directamente en
`hydrobox/actuators/{alias}/set` con aliases `pump`, `fan`, `light` y
`doser_a|b|c`. Ese flujo no usa commands v1 ni evidencia ACK y debe migrarse
antes de retirar MQTT legacy.

## Rutas sin consumidor Mobile encontrado en el workspace

No se encontraron referencias Mobile actuales a:

- `GET /api/actuadores`;
- `GET /api/config-sensores`;
- `GET /api/nutrientes`;
- `GET /api/seleccion-hortalizas`;
- `POST /api/actuador/estado`;
- `POST /api/actuador/cambiar-estado`.

Esto sólo es evidencia estática local. Las rutas continúan cubiertas por
`LegacyMobileApiContractTest`; no hay telemetría de uso desplegada ni inventario
de clientes externos, por lo que todavía no existe evidencia suficiente para
eliminarlas.

## Código Web sin ruta registrada

La búsqueda en `routes/*.php` no encontró rutas para:

- `ActuadoresController` y `Dashboard/ActuadoresView`;
- `SensoresController` y `Dashboard/SensoresView`.

Son **CANDIDATES FOR REMOVAL**, no eliminados en este checkpoint. Antes de
retirarlos se debe verificar referencias dinámicas, build, route list y suite
completa en un commit separado y reversible.

## Procedures y persistencia legacy aún alcanzables

- `sp_seleccionar_hortaliza` continúa tras
  `POST /api/hortaliza/cambiar`;
- `sp_cambiar_estado_actuador` continúa tras
  `POST /api/actuador/cambiar-estado`;
- los modelos hidropónicos legacy continúan usados por rutas `/api/*` y por los
  adapters de rollback;
- las migrations legacy no se convierten ni eliminan dentro de este corte.

No se encontró DDL versionado de esos procedures en `database/`; esta ausencia
ya era deuda del baseline y no se resuelve inventando SQL.

## Condiciones para retirar

1. Mobile migra a API v1 autenticada y deja de publicar MQTT directamente.
2. Tests Mobile y contract tests Web confirman los nuevos contratos.
3. Se obtiene evidencia operacional de cero uso para cada ruta legacy y se
   descartan consumidores externos.
4. Se acuerda y cumple la ventana de rollback.
5. Se retiran por capas: rutas/controllers, adapters, servicios MQTT, models y
   finalmente migrations/procedures; cada capa tiene diff y tests propios.
6. Ningún retiro presenta `desired`, publish o HTTP 202 como ACK físico.

## Siguiente acción segura

Mantener las rutas y el rollback. Continuar con el diseño/implementación de los
contratos que desbloquean la migración Mobile y el transporte seguro
(`HD-012`/`WB-007`), sin deployment ni credenciales reales.
