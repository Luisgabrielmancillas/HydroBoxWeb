# HydroBox Web — Baseline reproducible

Actualizado: **2026-09-06**
Estado: **IMPLEMENTED / WB-001**

## Alcance confirmado

- Laravel 12 sobre PHP `^8.2`.
- Blade, Tailwind, Alpine y Vite; Bootstrap ya no describe el build real.
- 23 migraciones Web **LEGACY** independientes del Core v3 del Desktop.
- Pest/PHPUnit ejecuta pruebas aisladas con SQLite `:memory:`.
- Composer y npm se instalan desde locks; el build versiona `public/build`.
- `.env.example` contiene únicamente defaults locales y marcadores abstractos.

La verificación canónica es:

```powershell
.\scripts\verify-web.ps1
```

Prueba validación de Composer/plataforma, instalación de ambos locks, sintaxis
de cada PHP versionado, suite Pest y build Vite. No conecta a MariaDB, MQTT,
correo ni servicios externos durante las pruebas.

## Evidencia del baseline

Entorno validado el 2026-09-06:

- PHP 8.3.32 y Composer 2.10.2.
- Node 26.5.0 y npm 11.17.0.
- Composer: 105 paquetes runtime y 49 de desarrollo fijados.
- npm lockfile v3: 278 entradas fijadas.
- Pest: 31/31 tests, incluidos contratos de caracterización Mobile legacy.
- Vite: 56 módulos transformados; build satisfactorio.

El fixture `UserFactory` representa una cuenta habilitada (`Activo`) y las
pruebas de autenticación/registro reflejan el comportamiento existente: login
hacia SCADA y alta como solicitud no autenticada. No se alteró esa política.

## Límites legacy declarados

Mobile consume actualmente esta superficie no versionada, cubierta por
characterization tests sin promoverla a contrato objetivo:

| Método | Ruta | Dependencia principal |
|---|---|---|
| POST | `/api/login` | `email`, `password`; devuelve `success/message/user` sin token |
| GET | `/api/sensores` | IDs y nombres físicos legacy |
| GET | `/api/registro-mediciones` | columnas agregadas `*_value` y `fecha` |
| GET | `/api/hortaliza/actual` | `id_hortaliza`, `nombre`, `seleccion` |
| POST | `/api/hortaliza/cambiar` | `id_hortaliza` + procedure no versionado |

- `routes/api.php` expone rutas sin middleware de autenticación visible.
- `sp_cambiar_estado_actuador` y `sp_seleccionar_hortaliza` son requeridos por
  dos endpoints, pero sus definiciones no están versionadas en el repositorio.
- El esquema de migraciones contiene tablas/nombres legacy y no equivale a DB
  v2/v3 del Desktop.
- `MqttActuatorsClient` publica directamente sin TLS configurado, command ID,
  expiración, deduplicación ni ACK real; además absorbe fallos de transporte.
- No existe CI versionado todavía. `.github/` dejó de estar ignorado para que
  una fase posterior pueda añadirlo deliberadamente.
- Los assets compilados se mantienen versionados porque así está organizado el
  checkout actual; el verificador los regenera desde el lock.

Estos puntos se congelan como **TRANSITIONAL / DEUDA**, no como contratos
objetivo. WB-001 no moderniza API, autenticación, MQTT ni DB.

## Protección de datos y secretos

- Nunca migrar una DB compartida/desconocida para verificar este baseline.
- No usar `hydrophonic_sys` como base destructiva.
- `.env.testing.example` usa SQLite en memoria y una clave fija solo de test.
- `.env`, `.env.testing`, passwords, tokens y claves reales permanecen fuera de
  Git.

## Siguiente dependencia

WB-002 debe diseñar la API central v1/OpenAPI antes de fijar el envelope de
sync/offline HD-012. Cambiar rutas consumidas por Mobile, identidad, claves
lógicas o estados compartidos es HARD GATE y requiere decisión explícita.
