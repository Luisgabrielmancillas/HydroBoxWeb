# HydroBox API v1 — modelo de seguridad

Actualizado: **2026-10-23**

Estado: **ACCEPTED / IMPLEMENTADO PARCIALMENTE**. El diseño WB-002 fue aprobado
el **2026-09-06**. La autenticación humana se implementó y validó localmente el
**2026-09-15**; identidad Edge productiva, credenciales e infraestructura real
continúan pendientes y no se realizó deployment.

## Principios

- Denegar por defecto; autenticar no implica autorizar.
- HTTPS obligatorio; HTTP solo para test loopback aislado.
- MariaDB y MQTT no se exponen a clientes Mobile/Web.
- Passwords, access tokens, refresh tokens y credenciales Edge se almacenan
  hasheados o en secret stores; nunca en logs, URLs, analytics ni Git.
- Cada operación comprueba estado activo, scopes y membresía de `site_key`.
- Identidades humanas y de servicio son diferentes. Edge no suplanta usuarios.
- El backend registra request UUID, principal UUID, sitio, operación, resultado
  y latencia sin registrar bodies sensibles.

## Autenticación humana aceptada

Mobile usa un access token opaco breve y un refresh token rotatorio. El login
recibe email/password una vez; Mobile debe borrar `passwordPlain` y guardar
tokens solo en almacenamiento seguro del sistema.

Parámetros iniciales aceptados:

- access token: 15 minutos;
- refresh token: 30 días máximos;
- rotación en cada refresh;
- detección de reuse revoca toda la familia;
- logout revoca la familia actual;
- los grants de cámara API nuevos pertenecen a esa familia: logout/reuse no
  corta viewers de otras familias ni de SCADA con cookie, incluso de la misma
  cuenta. La revocación global por seguridad sí cierra todos. Ver
  `CAMERA_CLIENT_LIFECYCLE.md` para rollout de grants antiguos sin ownership;
- cambio de password, suspensión o baja revoca todas las familias;
- tokens guardados hasheados en servidor y comparados en tiempo constante.

Implementación actual: `POST /api/v1/auth/token`, `POST
/api/v1/auth/refresh`, `POST /api/v1/auth/logout` y `GET /api/v1/me` usan
Sanctum y una tabla separada de familias refresh. El servidor entrega cada
secreto solo al emitir/rotar; persiste hashes, UUID público del principal y
fechas de expiración. Reuse, expiración, revocación, scopes, rate limit y
respuesta uniforme se cubren con SQLite aislado. Aplicar la migration a un
entorno real y desplegar siguen siendo acciones separadas.

La sesión Blade Web puede continuar con cookie `Secure`, `HttpOnly`,
`SameSite=Lax/Strict` y CSRF. No se entrega refresh token al JavaScript del
navegador. CORS usa allowlist exacta y nunca `*` con credenciales.

## Identidad Edge aceptada

Edge usa un principal de servicio distinto, ligado a un único `site_key` y
`device_key`, con scopes `telemetry:write`, `sync:write` y `sync:read`. No puede
administrar usuarios ni definir reglas por sí mismo.

El principal separado y sus scopes están aceptados. El bootstrap/rotación
concretos permanecen PENDIENTES para la fase de seguridad del servidor: no se
crea una clave real en WB-002. La infraestructura debe permitir revocación por
dispositivo, rotación sin reinstalar la aplicación y, posteriormente, mTLS si
el servidor universitario lo soporta.

## Scopes

| Scope | Capacidad |
|---|---|
| `profile:read` | identidad/sesión propia |
| `profile:write` | solo perfil/password propios, ambos roles humanos, ETag de UUID+versión; nunca administración de otras cuentas |
| `user:read`, `user:write` | solo administrator: gestionar OTRAS cuentas visibles por sitio; alta+membresía atómicas, edición/estado/baja lógica/reset con ETag UUID:versión. Sin cambio de rol existente ni reset propio por esta vía. No se emiten a operator |
| `catalog:read` | catálogos/rangos lógicos |
| `cycle:read`, `cycle:write` | consultar o gestionar ciclos |
| `telemetry:read`, `telemetry:write` | consultar o ingerir mediciones |
| `command:read`, `command:write` | consultar o crear órdenes |
| `dosing:read`, `dosing:write` | historial o dosis manual |
| `automation:read`, `automation:write` | calendarios/ejecuciones y definiciones humanas Smart Rules; WRITE solo admin, Smart Rules solo pausadas |
| `alert:read`, `alert:acknowledge` | alertas y acuse humano |
| `sync:read`, `sync:write` | feed/outbox exclusivo Edge |

## Matriz rol→scope aceptada

Esta matriz conservadora fue aceptada el 2026-09-06:

| Capacidad | Operator | Administrator | Edge service |
|---|---:|---:|---:|
| Perfil, catálogos, ciclos, telemetría, commands, alertas — lectura | sí | sí | no |
| Editar perfil/password propios (DEC-089) | sí | sí | no |
| Listar/consultar/crear/editar/desactivar/reset de otras cuentas del sitio (DEC-089) | no | sí | no |
| Acusar alerta | sí | sí | no |
| Crear command físico | no | sí | no |
| Dosificación manual | no | sí | no |
| Crear/cambiar ciclos | no | sí | no |
| Gestionar Automation | no | sí | no |
| Ingerir telemetría/eventos y leer feed Edge | no | no | sí, solo su sitio |
| Gestionar usuarios/sitios/credenciales | no | sí | no |

Desktop legacy deja a operator entrar a ActuatorView, Web legacy exige admin
para mutaciones SCADA y Mobile legacy no recibe rol. La migración v1 aplicará
la matriz anterior; ampliarla cambia capacidad de producto y exige una nueva
decisión explícita.

## Rate limit y abuso propuestos

| Clase | Límite inicial | Clave |
|---|---:|---|
| login/refresh | 5/min | cuenta + IP, respuesta uniforme |
| lectura humana | 120/min | principal + sitio |
| mutación no física | 30/min | principal + sitio |
| command/dosing | 10/min | principal + sitio |
| batches Edge | 60/min | device + sitio; backpressure con Retry-After |

Los valores son configuración, no constantes de dominio. Dosing además necesita
límites físicos Edge/firmware; rate limiting HTTP no es protección de hardware.

## Respuestas y filtrado

- 401: credencial ausente/inválida/expirada/revocada.
- 403: autenticado sin scope; nunca revela recursos de otro sitio.
- 404: recurso inexistente o fuera de membresía, para evitar enumeración.
- 409: conflicto de lifecycle/idempotencia.
- 412: versión ETag obsoleta.
- 422: validación por campo sin echo de passwords/tokens.
- 429: límite excedido con `Retry-After`.

Los errores de DB/MQTT/Edge se traducen a códigos estables; no retornan SQL,
stack traces, broker host, topic privado ni payload serial.

## Operación requerida antes de deployment

- TLS y headers seguros en reverse proxy.
- Secret manager/rotación y separación DEV/TEST/PROD.
- Logs estructurados con redacción y retención.
- auditoría de login, revocación, cambios de permisos y órdenes físicas;
- backups/restores probados y DB no pública;
- ACL MQTT por sitio, comandos no-retained y autenticación backend↔Edge;
- alertas por abuso, fallos de auth y credenciales Edge revocadas;
- pruebas de autorización cross-site, token reuse, CSRF/CORS y rate limit.

Nada de esta lista autoriza deployment real ni introducir credenciales.

## Registro de autoridad local (DEC-095, implementado 2026-10-25)

`POST /api/v1/sites/{site_key}/sync/control-authority` pertenece a esta misma API,
no a un backend de recuperación local. Requiere bearer Edge activo, `sync:write`
y sitio/dispositivo configurados; un token humano administrador no lo sustituye.
La autorización precede incluso a la lectura de un recibo duplicado. Comparte
el rate limiter Edge existente y responde429 con `Retry-After`.

Admite como máximo4096 bytes de JSON UTF-8 estricto, objeto cerrado/plano de
once campos del contrato compartido. Rechaza claves duplicadas, incluso nombres
con escapes equivalentes, y floats/bools/strings en lugar de enteros. No refleja
el cuerpo inválido ni SQL en errores. `Idempotency-Key` debe ser UUID canónico
igual a `change_uuid`. Headers mal formados422, diferente UUID válido409,
cuerpo demasiado grande413, forma422, conflicto causal409. La identidad válida
del cuerpo debe coincidir con el principal/path o responde403; scope de despliegue
ajeno/principal inactivo404. Configuración o Core v9 no disponibles503.

Hecho, recibo y cabeza se confirman atómicamente. Duplicados exactos conservan
hash/fecha originales sin restaurar una cabeza antigua; no hay rebase automático.
Una intervención exige el hecho local original ya registrado y actor
`local_recovery` del mismo ámbito/actuador, utilizable una sola vez en el historial.
El recibo201/200 solo prueba metadata durable: no controla actuadores, no prueba
el transcurso del periodo, no publica MQTT ni fabrica ACK. Productor Edge,
admisión humana y ejecución v2 siguen pendientes, sin deployment autorizado.
