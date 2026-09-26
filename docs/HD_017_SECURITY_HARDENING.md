# HD-017 — Web security hardening

Actualizado: **2026-09-25**

Estado: **IMPLEMENTACIÓN COMPLETA LOCALMENTE / CI PENDIENTE DE PUSH**.

## Controles implementados

- `/notificaciones` y `/traducir` requieren sesión autenticada, activa y
  verificada; ambos usan un bucket de 30 requests/minuto por actor+IP.
- Traducción acepta únicamente `es|en`, entre 1 y 50 textos y 500 caracteres
  por texto antes de invocar al proveedor externo.
- API v1 separa límites por riesgo: lectura 120/min, escritura 30/min, mutación
  física 10/min y Edge/Sync 60/min.
- Todas las respuestas añaden headers anti-sniffing, anti-framing, referrer,
  permissions, opener y una CSP compatible que restringe framing/base/forms.
  HSTS se emite únicamente sobre requests HTTPS.
- Producción falla durante bootstrap si tiene debug, clave vacía, URL no HTTPS,
  cookies inseguras/no HttpOnly/no cifradas, SameSite débil, source legacy, DB
  remota sin CA o MQTT v1 incompleto. Los errores nombran variables, nunca
  valores.
- `composer.lock` y `package-lock.json` se actualizaron dentro de sus constraints:
  Composer pasó de 52 advisories a 0 y npm de 13 a 0.
- Las once rutas `/api/*` Mobile legacy y la API separada `chatify/api/*` no se
  registran por defecto. Dos flags explícitos permiten un rollback temporal sin
  borrar código ni persistencia. API v1 y Chatify Web autenticado continúan
  disponibles.
- CI Web ejecuta sintaxis, 195 pruebas, Composer/npm audit y build Vite con
  actions fijadas por SHA. Dependabot queda configurado para Composer, npm y
  GitHub Actions.

## Evidencia local

- Pest: **195 passed / 2,255 assertions**.
- Tests focales de gate/rollback: **12 passed / 79 assertions**.
- Composer validate: válido; Composer audit: **0 advisories**.
- npm audit: **0 vulnerabilities**.
- Vite 7.3.6: build correcto en directorio temporal aislado.
- Pint focal sobre los archivos PHP del gate: correcto.

El Pint global aún reporta estilo histórico fuera de este alcance; no se hizo
un rewrite masivo. `public/build` no se regeneró ni se incluyó porque conserva
tres cambios locales del usuario.

## Configuración productiva mínima

Además de secretos gestionados fuera de Git:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://<host>
APP_KEY=<secret>
SESSION_SECURE_COOKIE=true
SESSION_HTTP_ONLY=true
SESSION_ENCRYPT=true
SESSION_SAME_SITE=lax
HYDROBOX_WEB_DOMAIN_SOURCE=core
HYDROBOX_LEGACY_API_ENABLED=false
HYDROBOX_CHATIFY_API_ENABLED=false
```

Una DB remota requiere su CA. MQTT v1 habilitado requiere host, client ID, CA,
certificado y private key. La validación no comprueba todavía infraestructura
real; deployment permanece gated.

## Gate legacy aceptado

`DEC-073` autoriza el cierre fail-closed: el arranque normal no registra las
superficies `SEC-001`/`SEC-002`. Para rollback controlado se puede activar
temporalmente `HYDROBOX_LEGACY_API_ENABLED=true` o
`HYDROBOX_CHATIFY_API_ENABLED=true`, registrar motivo/ventana y volver a
`false`. Las pruebas ejercitan el contrato legacy mediante opt-in sin reabrirlo
para el resto de la suite.

Esto mitiga la exposición Critical, pero no equivale a eliminar código, tablas o
procedures. El retiro definitivo sigue sujeto a evidencia operacional de cero
consumidores. Infraestructura, credenciales, restore drill y revocación reales
permanecen pendientes de un entorno autorizado.
