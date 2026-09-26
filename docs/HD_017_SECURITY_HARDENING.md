# HD-017 — Web security hardening

Actualizado: **2026-09-25**

Estado: **SLICE A IMPLEMENTADO LOCALMENTE / CI PENDIENTE DE PUSH**.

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
- CI Web ejecuta sintaxis, 193 pruebas, Composer/npm audit y build Vite con
  actions fijadas por SHA. Dependabot queda configurado para Composer, npm y
  GitHub Actions.

## Evidencia local

- Pest: **193 passed / 2,236 assertions**.
- Tests focales de seguridad: **12 passed / 77 assertions**.
- Composer validate: válido; Composer audit: **0 advisories**.
- npm audit: **0 vulnerabilities**.
- Vite 7.3.6: build correcto en directorio temporal aislado.
- Pint focal sobre los 11 archivos modificados: correcto.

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
```

Una DB remota requiere su CA. MQTT v1 habilitado requiere host, client ID, CA,
certificado y private key. La validación no comprueba todavía infraestructura
real; deployment permanece gated.

## Riesgos fuera de este slice

- Las rutas legacy `/api/*` continúan anónimas por compatibilidad WB-006.
- Chatify API continúa cargada con middleware `api` solamente.

Ambas superficies están registradas como `SEC-001`/`SEC-002` y `DEC-073`. Su
retiro o cambio incompatible requiere decisión explícita; bloquean el cierre de
HD-017, pero no justifican omitir los controles compatibles de este documento.
