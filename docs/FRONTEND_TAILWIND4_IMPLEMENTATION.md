# SEC-WEB-01 — Tailwind 4, corte publicado y verificado

## Seguimiento2026-11-03 — avisos nuevos en el checkpoint publicado

Push autorizado e17a867 publicado a feature-valencia. Su CI41601066318 falló
en las auditorías previas a las pruebas: symfony/mime7.4.19
(CVE-2026-45070/PKSA-wtxr-p26d-nn42) y follow-redirects1.16.1
(GHSA-mrwp-f3q8-3g9p). No fue un error de cuota ni se deshabilitó el gate.

Parche local limitado a symfony/mime7.4.22 y follow-redirects1.16.2 en sus
locks, manteniendo manifests, rangos y todas las demás versiones. La prueba
que fija el baseline de seguridad ahora exige exactamente1.16.2. Avisos y
parches contrastados con https://symfony.com/cve-2026-45070 y
https://github.com/advisories/GHSA-mrwp-f3q8-3g9p.

Composer validate/audit PASS, npm ci y audit0 PASS, Vite PASS y32 Node PASS;
615 Laravel/5002 aserciones PASS25.67s con SQLite en memoria. Pest no pudo abrir
su bootstrap existente dentro del sandbox; la corrida efectiva con permiso
de ejecución fuera de sandbox pasó sin modificar tests, DB ni configuración.
Publicación/CI propia del parche todavía pendientes. Sin migración o despliegue.

## Seguimiento2026-10-20 — parches compatibles de CI

Run39512254928 sobre2256351: backend SUCCESS (262 Laravel/2736 aserciones,
Composer audit sin avisos); frontend FAILURE por npm audit, no por el historial
API. Dos paquetes high: follow-redirects1.16.0 (GHSA-q3jh-wrc6-jgq8 y
GHSA-8r9p-f939-6h3c) y Vite7.3.6 (GHSA-698v-4r3x-3vcv, GHSA-r825-w8mm-5pxw,
GHSA-587h-7wmj-h5pm). El verificador no omite ni rebaja ese gate.

Corrección local: únicamente lock follow-redirects1.16.1 y Vite7.3.7 con
metadatos/integridades consultados al registro npm; mismos rangos package.json,
versión mayor y demás dependencias. Baseline de test explícito actualizado a
esos parches, sin relajar comparaciones. npm ci --ignore-scripts --no-audit,
audit con el umbral CI:0 vulnerabilidades, build y20 Node (13 cámara/7 estilos)
PASS en Node26.5.0 local. Assets versionados sin cambios. Primera pasada de
estilos falló por pin antiguo esperado7.3.6; ajustado y siete finales PASS.
Push/CI nueva pendientes; no declarar este fix ya verificado en CI/Node22.

## Corte original Tailwind 4

2026-10-10. DEC-081 fue aceptada por el usuario: migración **solo Web**, UI y
funciones preservadas, navegadores modernos. `c5c7b8d` publicado con autorización;
**CI propietaria `38115890458` SUCCESS en backend y frontend**.
No cerrar #27/Web #10 por este corte.

## Cambio real

- Tailwind/@tailwindcss/vite 4.3.3 y forms 0.5.11 fijados. Se retira el compiler
  v3 y autoprefixer; no overrides ni ignorar audit. Vite usa un único compiler.
  PostCSS queda para el adaptador del build, no como segundo Tailwind.
- Fuentes CSS explícitas: Blade, JS y paginación Laravel. No se depende de
  storage/framework/views compilado ni del contenido accidental de todo el repo.
  Config JS se carga explícitamente y conserva forms/Figtree/fallbacks.
- Selector .dark manual, paleta completa v3 en tailwind-v3-colors.css y
  defaults de borde/placeholder/cursor/dialog/ring conservados.
- 27 templates reciben solo equivalencias de clases (sombras, outline,
  blur/radius, shrink, ring) y el ajuste responsive leading de la landing.
  Auditoría mecánica contrastó **todo su contenido** contra HEAD: sin cambios
  en lógica PHP/JS, identidades, permisos, campos, rutas ni acciones.
- No cambios a Laravel/Composer, Alpine, axios, plugin Laravel, Vite o
  concurrently como roots; se mantiene su baseline. Cambios transitivos de
  Tailwind incluyen su runtime/oxide/lightningcss/jiti/resolve y helpers.
- Assets CSS y manifest coherentes; el bundle JS conserva app-CA9FlYmL.js.
  El CSS v3 versionado se sustituye por el generado v4, recuperable desde Git.

## Regresión encontrada y corregida

El primer render v4 hacía que el CSS sin capas heredado ganara a las utilities,
ocultando el título claro y sustituyendo Figtree. **No se dio por válido el build
solo porque compilaba**. `scripts/tailwind-v3-cascade.js` aplana únicamente las
capas del entry app.css después del compiler y antes del hash/finalización Vite.
Mantiene reglas, orden y condicionales; se recupera la cascada especificidad/orden
v3 sin reescribir el CSS legacy, Chatify ni estilos inline.

El hero landing también conserva el line-height responsive anterior. Diferencias
de layout de formularios falsas se corrigieron en el renderer QA (que debe
conservar las clases del form, no alterar producción para acomodar una fixture).
No se modificó validación ni envío de formularios reales.

## Evidencia local

- `npm ci --no-audit --no-fund`: reproducible. `npm audit --audit-level=high
  --omit=optional`: **0 vulnerabilidades**; braces/micromatch/fast-glob/
  postcss-nested/selector-parser ausentes del lock, no simplemente omitidos.
- Vite build PASS. **13/13 Node cámara**, **7/7 Node estilos**. CI y verificador
  canónico ejecutan ambos; audit local utiliza el mismo umbral que CI.
- **223/223 Laravel, 2440 assertions**, SQLite en memoria. Contratos/Core/scopes
  no cambiaron. `scripts/verify-web.ps1 -SkipInstall` **PASS completo**: Composer,
  sintaxis de 305 PHP, SQLite/Pest, audit, build, 13 cámara, 7 estilos y locks
  sin cambios durante el verificador. Diff/staging revisados; no es CI remota.
- 40 pares de casos UI sintéticos: diez páginas reales Blade × dos temas ×
  1280×800 / 390×844. Colores/textos/fuentes/geometría redondeada de headings
  y ausencia de overflow coinciden con v3 en **40/40**. Se revisaron renders
  clave login/landing/SCADA y se archivaron screenshots/JSON fuera de Git.
- `scripts/render-frontend-qa.php` permite reproducir las fixtures sin .env
  real, DB persistente ni red de dominio. Se eliminan scripts/acciones y assets
  externos: **no prueba de navegación interactiva, gráficos cargados, modales,
  media, píxel perfecto integral ni acceptance en Firefox/Safari físicos**.
  Baseline usa CSS v3 guardado y equivalencias inversas de clases; no se inventa
  una captura histórica del usuario. Chatify mantiene sus CSS propios sin cambios;
  no se presenta como sesión Chatify interactiva probada.

Artefactos locales: `.hydrobox-review-20261010/web-tailwind4/` (raíz workspace),
comparison.json, candidate-scada-dark.jpg y candidate-login-light.jpg. El server
de revisión solo sirve estáticos sintéticos en loopback; no backend, tokens,
credentials, API, DB, broker, publisher/Jetson o deployment reales.

## Continuidad

El run `38115890458` verifica el SHA completo de `c5c7b8d`: Composer audit sin
avisos, 223 Laravel/2440 assertions, npm audit 0, Vite build, 13 Node cámara y
7 Node estilos, sobre PHP 8.3 y Node 22/Linux. Los runs rojos anteriores son
históricos y no se borran ni se presentan como runs verdes.
SEC-WEB-01 y CAM-03 quedan verificados por sus CI propietarias a nivel software.
Mobile `7edf927` tiene CI `38107521544` verde. Pins inmutables publicados en
Desktop `1fa25e6` con autorización; spine `38116391101` SUCCESS. Su artifact
confirma esas tres refs, outcome=passed y seis fronteras: contratos, Sync, MQTT,
simulación Core/Edge/Firmware, Web focal y Android. No es hardware/deployment
ni verificación de cambios Desktop ERR-02 posteriores. El checkpoint Web
`248985d` también tiene CI `38116395335` backend/frontend SUCCESS.
La CI frontend no instala Composer: genera app-Bg1cRZQg.css en lugar del
app-BYa5qUuI.css versionado/revisado con vendor instalado. Reproducción aislada
Linux/Node 22 confirma la causa: sin vistas vendor faltan solo seis utilities
no usadas por Blade/JS de HydroBox, sin cambios en declaraciones compartidas.
Con las mismas vistas de paginación instaladas, Linux y Windows generan CSS
byte-idéntico (SHA256 8d76cce5b3eb76a967586f4135f9aea960f69866b78d7620a47760c398371327).
No afirmar igualdad byte a byte entre jobs con inputs distintos ni introducir
un rediseño para eliminar utilities inactivas. Contenedores temporales cerrados;
comparación fuera de Git en el directorio de evidencia local.
Los gates operativos/de cámara real, CTRL-01, PERF-01 y ERR-02 siguen vigentes.
