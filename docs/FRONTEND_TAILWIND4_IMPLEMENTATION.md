# SEC-WEB-01 — Tailwind 4, corte implementado localmente

2026-10-10. DEC-081 fue aceptada por el usuario: migración **solo Web**, UI y
funciones preservadas, navegadores modernos. Implementación local; **push y
CI propietaria nuevos todavía pendientes**. No cerrar #27/Web #10 por este corte.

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

El último run publicado Web todavía falla audit sobre el código anterior.
Publicar este módulo requiere nueva autorización y verificar backend/frontend
CI antes de dar SEC-WEB-01/CAM-03 por cerrados a nivel software o actualizar
pins de la transversal. Mobile `7edf927` ya tiene CI `38107521544` verde.
Los gates operativos/de cámara real, CTRL-01, PERF-01 y ERR-02 siguen vigentes.
