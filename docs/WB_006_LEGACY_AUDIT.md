# WB-006 — Auditoría de dependencias Web legacy

Actualizado: 2026-09-07

Estado: **AUDIT COMPLETE / MIGRATION IN PROGRESS**

Esta auditoría describe el código real de la rama `feature-valencia` después de
WB-005. No autoriza eliminar tablas, procedures, rutas ni contratos consumidos.

## Fuentes de datos actuales

- `DB_*`: autenticación, chat, datos Web históricos y modelos Eloquent legacy.
- `HYDROBOX_CORE_DB_*`: Core v4 mediante repositories `App\Repositories\Core`.
- MQTT directo: `MqttActuatorsClient`, usado por SCADA legacy.
- API v1: superficie versionada implementada sobre Core, todavía sin consumidor
  Web de presentación.

## Inventario por vertical

| Vertical | Consumidor Web | Dependencia legacy comprobada | Destino canónico | Riesgo/orden |
|---|---|---|---|---|
| Landing | `WelcomeController` | `seleccion_hortalizas`, `config_sensores`, IDs 1–6 | crops/ranges por keys | lectura; migrar después del dashboard |
| Dashboard | `DashboardController`, `dashboard.blade.php` | selección, rangos y columnas anchas de `registro_mediciones` | ciclos, catálogos y telemetry Core | primera vertical de lectura |
| Comparación | `ComparacionController` | mismos IDs/mapas y última medición legacy | telemetry + ranges Core | reutilizar adapter de presentación |
| Notificaciones | `NotificacionController` | calcula alertas desde filas/IDs legacy | posterior fase de alertas | no confundir cálculo actual con Rule Engine |
| Historial/PDF | `HistoryController` | queries/aggregates de `RegistroMediciones`, crop ID | telemetry paginada por keys/UTC | requiere preservar filtros y paginación |
| Hortalizas | `HortalizasController` | flag `seleccion`, update masivo e ID numérico | crop cycle activo | mutación requiere semántica explícita de cambio de ciclo |
| SCADA lectura | `ScadaController` | `registro_actuador` e IDs→device aliases | actuator state Core | mostrar desired/reported/availability separados |
| SCADA control | `ScadaController` | MQTT directo, estado optimista y dosis temporizada | commands/dosing v1 | alto riesgo; coordinar WB-007/HD-012 |
| API Mobile legacy | `DataApiController`, `SeleccionHortalizaApiController`, `RegistroActuadorApiController` | modelos, IDs y dos stored procedures | API v1 | conservar hasta migrar Mobile y probar cero consumidores |
| Usuarios/chat | controllers y tablas Laravel/Chatify | esquema propio Web | permanece Web-owned | fuera de migración Core |

## Stored procedures y rutas críticas

- `sp_seleccionar_hortaliza(?)`: llamado por `POST /api/hortaliza/cambiar`.
- `sp_cambiar_estado_actuador(?, ?)`: llamado por
  `POST /api/actuador/cambiar-estado`.
- Ambos endpoints son legacy y forman parte del contrato Mobile congelado.
- `GET /hortalizas/seleccion-actual` consulta el modelo legacy desde una closure.
- `POST /scada/actuators/toggle` y las rutas de dosis publican MQTT directo.

Los procedures no están versionados en este repositorio. Retirarlos antes de
migrar Mobile rompería un contrato compartido y requiere evidencia/gate.

## Incompatibilidades confirmadas

- Legacy usa IDs numéricos; Core/API usa `crop_key`, `sensor_key`,
  `actuator_key`, UUID y UTC.
- `registro_mediciones` almacena seis sensores como columnas; Core normaliza
  batches y values, conservando ausencia distinta de cero.
- El flag `seleccion=1` no equivale por sí solo al ciclo activo Core.
- SCADA mezcla intención, publicación y estado local; Core separa
  desired/sent/ACK/reported y dosing request/aplicación confirmada.
- Los aliases MQTT legacy no son contrato físico aceptado.

## Hallazgos que se preservan para otras fases

- Rutas de notificaciones y selección actual quedan fuera del grupo autenticado
  visible en `routes/web.php`; seguridad debe tratarlas de forma explícita.
- `ActuadoresController` y `SensoresController` existen, pero no tienen una ruta
  Web activa comprobada en el archivo actual. No se eliminan sin búsqueda de
  consumidores externos.
- La ruta de exportación de historial aparece declarada dos veces con distinto
  middleware. Es deuda independiente; no se corrige dentro del primer slice.
- `MqttActuatorsClient` registra topic y payload ante error y no configura TLS;
  su sustitución pertenece a WB-007, no al adapter de lectura.

## Conclusión de auditoría

La migración segura debe ser por verticales y mediante ports internos, no por
HTTP loopback ni por reemplazo global de modelos. Dashboard es el primer slice:
solo lectura, contrato de presentación pequeño y datos Core disponibles. El
fallback legacy será explícito y nunca se activará automáticamente ante un fallo
Core, para evitar mostrar datos de otra fuente sin advertencia.
