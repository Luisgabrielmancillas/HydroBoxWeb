# SEC-WEB-01 — migración frontend propuesta

2026-10-10. **ACCEPTED (DEC-081) / PUBLICADO `c5c7b8d` / CI `38115890458` SUCCESS**.
El usuario aceptó la propuesta y los mínimos Web. Ver
`FRONTEND_TAILWIND4_IMPLEMENTATION.md` para cambio/evidencia. El diseño inicial
y el probe de abajo conservan trazabilidad; no deployment, API, DB o hardware.

## Por qué un corte propio

Web `20f6f97` ya está publicado. CI `38107523680` confirma backend SUCCESS y
frontend FAILURE en audit: 5 high / 2 moderate de la cadena Tailwind 3. No
restan los avisos shell-quote/source-map-js corregidos. Build/Node remoto se
queda skipped; el baseline local mantiene build + 13 Node verdes.

Un override de selector-parser 7 no retira braces. Permanecer en Tailwind 3
esperando parche mantiene el gate abierto. Un fork local de sus dependencias
añadiría mantenimiento de seguridad propio. Se recomienda migración acotada
a Tailwind 4, **sin rediseñar páginas ni desactivar npm audit**.

## Inventario real

- Vite 7.3.6 + laravel-vite-plugin 2.0.1; usa PostCSS/Tailwind 3.4.18 y
  autoprefixer. @tailwindcss/vite 4.1.14 está instalado pero no registrado.
- CSS app usa tres directivas @tailwind, 21 líneas @apply y componentes
  card/card-soft/muted/pill; config JS declara Figtree, darkMode class y forms.
- 74 templates Blade. 26 contienen shadow-sm/outline-none/blur/radius del grupo
  que necesita equivalencia; el layout también genera flex-shrink-0 por JS.
- Tema lo activa la clase .dark en html (incluido anti-FOUC), no exclusivamente
  la preferencia del OS. Hay paginación sobrescrita, forms, modales y SCADA.
- Los assets public/build están versionados; source, bundle y manifest deben
  cambiar de forma coherente, nunca publicar solamente el manifest.

## Prueba de viabilidad, no migración

Lock aislado fuera de repos en
`.artifacts/web-tailwind4-probe-20261010/`, sin instalar node_modules ni ejecutar
scripts: tailwindcss/@tailwindcss/vite 4.3.3, forms 0.5.11, el resto de roots
actuales fijados (Alpine 3.15.0, axios 1.20.0, concurrently 9.2.5, plugin Laravel
2.0.1, PostCSS 8.5.28, Vite 7.3.6), sin autoprefixer. Resolución lock-only y
`npm audit --audit-level=high --omit=optional`: **0 vulnerabilidades**.
También se comprobó ausencia de braces, micromatch, fast-glob, postcss-nested
y postcss-selector-parser en ese árbol. No garantiza audit futuro, build,
compatibilidad visual, browser ni seguridad integral. El lock de Web no cambió.

## Alcance aceptado

1. Fijar versiones del candidato y registrar @tailwindcss/vite en Vite.
   Retirar solamente configuración/deps PostCSS ya reemplazadas; no actualizar
   Alpine, axios, Laravel, cámara o dependencias de otros repos por costumbre.
2. Migrar import CSS y cargar config compatible explícitamente (o trasladar
   solo sus valores a CSS). Conservar Figtree/fallbacks y forms sin reset doble.
   Registrar fuentes Blade/JS/paginación; no depender de vistas compiladas
   locales o del contenido accidental de vendor para generar estilos.
3. Mantener el selector .dark, clases completas de estados y estilos dinámicos.
   Ajustar las equivalencias encontradas de sombra/outline/radius/blur, rings,
   bordes, gradientes, espacios y preflight según el caso; preservar aspecto
   y accesibilidad. No hacer un reemplazo masivo sin revisión.
4. Recompilar assets y verificar todas las páginas principales y permisos.

La [guía oficial](https://tailwindcss.com/docs/upgrade-guide) recomienda plugin
Vite y documenta cambios incompatibles. Propone soporte **Safari >=16.4,
Chrome/Edge >=111 y Firefox >=128**. Aceptar ese mínimo de Web forma parte de
la decisión; no cambia minSdk Android ni el documento de cámara Mobile.
No afirmar compatibilidad con navegadores anteriores sin evidencia.

[Fuentes explícitas](https://tailwindcss.com/docs/detecting-classes-in-source-files)
permiten incluir vistas no detectadas por defecto. El
[tema manual](https://tailwindcss.com/docs/dark-mode) conserva la activación
por selector; [forms](https://github.com/tailwindlabs/tailwindcss-forms) soporta
la integración v4. Estas referencias guían la propuesta, no prueban HydroBox.

## Criterio de salida

- npm ci reproducible desde el nuevo lock; audit CI igual, sin ignore/force,
  sin cadena vulnerable; build, 13 Node y Laravel/verificador verdes.
- Tests de CSS/source discovery (paginación, estados inyectados JS, forms,
  tema y componentes), no aceptar solo que Vite termina sin errores.
- Revisión visual con datos sintéticos, perfiles principal/admin/usuario,
  light/dark y tamaños desktop/móvil: landing, auth, Dashboard, Comparación,
  Historial/PDF, cultivos, usuarios, notificaciones, SCADA y Chatify autenticado.
  Sin DB persistente, API/relay/broker reales, cámara física o secretos.
- Diff revisado, assets completos, commit local y push solo autorizado;
  actualizar pins/spine después de CI propietaria Web y Mobile verde.

Rollback: revertir el commit del módulo y sus assets/lock como unidad si una
regresión obliga. Eso devuelve la deuda vulnerable y mantiene el gate abierto;
no declararlo una solución de seguridad ni desplegar el rollback como piloto.

## Decisión requerida

Aceptación del corte mayor y mínimos Web confirmada por el usuario. El push del
módulo `c5c7b8d` fue autorizado y realizado; backend/frontend de `38115890458`
pasaron audits, tests y build. No se ejecutó audit fix --force.
La siguiente unidad es repetir el spine con pins verificados, no cerrar
#27/Web #10/Mobile #10 ni asumir infraestructura o acceptance física.
