# WB-006 — Diseño de transición Web hacia Core/API v1

Actualizado: 2026-09-07

Estado: **IMPLEMENTED LOCALLY — RETIREMENT GATES REMAIN**

## Reglas del diseño

1. Los controllers Web dependen de ports de aplicación y DTOs de presentación.
2. El adapter Core reutiliza repositories de la frontera v1; no llama a la
   propia API por HTTP.
3. El adapter Core expone keys/UUID/UTC y nunca usa IDs numéricos como identidad
   compartida.
4. El adapter legacy existe solo como rollback explícito mediante
   `HYDROBOX_WEB_DOMAIN_SOURCE=legacy`.
5. El valor por defecto es `core`. Configuración inválida falla al resolver; un
   error Core no hace fallback silencioso a legacy.
6. Las rutas API legacy se mantienen side-by-side hasta que Mobile migre y haya
   evidencia de cero consumidores.
7. Las mutaciones físicas usan commands/dosing y no publican MQTT desde el nuevo
   adapter Web.

## Orden de slices

1. Dashboard: cultivo activo, rangos, última telemetría y gráfica reciente.
2. Comparación y notificaciones de lectura, compartiendo keys canónicas.
3. Historial/PDF con filtros UTC y paginación Core.
4. Catálogo de hortalizas y cambio de ciclo con semántica aceptada.
5. SCADA de lectura con desired/reported/availability separados.
6. SCADA de comandos/dosing sobre intents v1, coordinado con WB-007.
7. Retiro de rutas/models/procedures únicamente después de Mobile y cero
   consumidores comprobados.

## Slice 1 — contrato Dashboard

El port devuelve el mismo shape de presentación que el JavaScript actual:
`tempAire`, `humAire`, `tempAgua`, `ph`, `orp`, `nivelAgua`, `timestamp`, rangos,
datasets y promedios. Esa compatibilidad es local a la vista; la fuente Core
usa exclusivamente:

| Presentación | Core `sensor_key` |
|---|---|
| `tempAire` | `air_temperature` |
| `humAire` | `air_humidity` |
| `tempAgua` | `water_temperature` |
| `ph` | `ph` |
| `orp` | `orp` |
| `nivelAgua` | `water_level` |

La selección se deriva del único `crop_cycle` activo. Sin ciclo o sin
telemetría, la vista conserva sus estados vacíos; cero sigue siendo una lectura
real. Las últimas 20 muestras se filtran por `crop_key` y se ordenan para gráfica
sin convertir timestamps fuera de UTC en la persistencia.

## Slice 4 — catálogo y cambio de ciclo

Landing y Gestión de hortalizas comparten `CropManagementDataSource`. El adapter
Core obtiene catálogo/rangos mediante keys lógicas y deriva la selección del
único `crop_cycle` activo; el adapter legacy solo existe para rollback explícito.

El formulario Web envía `crop`, nunca `id_hortaliza`, y requiere rol
administrador. Una key debe existir y estar habilitada. Si ya es la activa, la
operación devuelve el ciclo actual sin insertar otro. Si cambia, una sola
transacción bloquea el catálogo habilitado y el ciclo activo, cierra el ciclo
anterior e inicia el nuevo con el mismo timestamp UTC, duración por defecto del
catálogo y `source=web`. No se equipara el flag legacy `seleccion` con un ciclo
Core ni se modifica el contrato Mobile legacy.

## Slice 5 — SCADA de lectura

`ScadaDataSource` compone el snapshot de cultivo/sensores con el catálogo de
actuadores. El adapter Core devuelve únicamente actuadores habilitados y conserva
sin fusionar `desired_state`, `reported_state`, `availability_key` y sus
timestamps. La UI usa `actuator_key`; un reported `null` se muestra como “Sin
dato” y no como apagado. La telemetría conserva cero y ausencia por separado.

Este corte no tradujo la publicación MQTT legacy a éxito. Antes del Slice 6, la
fuente Core deshabilitaba controles y los endpoints antiguos respondían 409 antes
de acceder a DB legacy o MQTT. El adapter `legacy` mantiene la operación anterior
únicamente como rollback manual.

## Slice 6 — SCADA commands y dosing

`ScadaControlGateway` separa las mutaciones de las lecturas. En modo Core, el
browser genera un UUID por intención y envía keys lógicas. Un toggle persiste un
command `set_state` con expiry corta; una dosis persiste `request_uuid`,
`nutrient_key` y mililitros. Ambos responden HTTP 202 y lifecycle `pending`.

La UI puede mostrar el nuevo `desired_state`, pero conserva el indicador físico
basado exclusivamente en `reported_state`. Aceptar la intención no significa
publicar, enviar, recibir ACK ni confirmar aplicación. Dosing no se convierte a
duración en Web: Edge mantiene la responsabilidad de calibrar y correlacionar la
ejecución. El endpoint stop MQTT no aplica a una intención Core y falla con 409.

En modo `legacy`, el gateway separado conserva los IDs/aliases, la escritura
optimista y MQTT anteriores sólo como rollback. No existe fallback automático
desde Core.

## Slice 7 — frontera de retiro

La reauditoría posterior a los slices Core detectó y migró la lectura de cultivo
del encabezado de Gestión de usuarios. El manifiesto
`WB_006_RETIREMENT_MANIFEST.md` separa ahora superficies Core, rollback Web,
rutas Mobile confirmadas, rutas sin consumidor local y controllers huérfanos.
Ausencia de referencias estáticas no equivale a cero uso operacional.

## Verificación y rollback

- contract tests del adapter Core con SQLite aislado;
- regresión del adapter legacy;
- feature tests de las tres rutas Dashboard;
- feature tests de Landing, catálogo, polling autenticado, autorización,
  selección idempotente y transición atómica del ciclo;
- feature tests de payloads lógicos, HTTP 202, lifecycle pendiente y rollback
  legacy aislado; adapter Core probado sin DB/MQTT reales;
- suite Web completa y build Vite;
- rollback operativo explícito: configurar `HYDROBOX_WEB_DOMAIN_SOURCE=legacy`
  y reiniciar/config-cache de la aplicación. No se modifica ni destruye Core.
