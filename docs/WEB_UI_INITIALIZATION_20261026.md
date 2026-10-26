# Tema y menú intermitentes en desarrollo — 2026-10-26

## Causa reproducida

En el login real de Herd se observó:
`TypeError: Cannot redefine property: mediaFetch`, en app.js al ejecutar
`Object.freeze(cameraMediaSecurity)`.

Ese objeto era el namespace de un import ESM nativo servido por Vite. No se
puede congelar directamente. La excepción interrumpía el entry compartido antes
de `Alpine.start()` y de la inicialización del tema. Afectaba tanto páginas con
sesión como login/landing. El build transformaba ese namespace en un objeto
ordinario y ocultaba el fallo durante la revisión anterior con assets compilados.

Se congela ahora una copia ordinaria del namespace, conservando las mismas
funciones y su inmutabilidad. No se cambió la seguridad del canal de cámara.
La corrección anterior del recorte responsive se conserva, pero no resolvía
este error independiente de inicialización.

## Carga por página

La navegación entre vistas es navegación completa de Blade mediante enlaces.
Las actualizaciones internas de datos ya usan fetch. Convertir las vistas en
navegación parcial requeriría coordinar inicialización/limpieza de scripts,
temporizadores, gráficos, modales y cámara, por lo que excede el ajuste sencillo
solicitado para la presentación. No se añadió otra arquitectura de navegación.

Se retiró Chart.js del layout global. Resumen e Historial cargan ahora una sola
copia diferida de la versión 4.4.1 ya usada por Historial. En las demás vistas no
se solicita. El entry de UI precede a esa biblioteca y Historial inicializa sus
gráficas en DOMContentLoaded, después de cargar los scripts diferidos.
Se eliminan solicitudes innecesarias y el script síncrono global; no se afirma
una mejora de latencia numérica sin una medición representativa.

## Verificación y límites

- **609 pruebas Laravel / 4934 aserciones**, todas correctas. La regresión nueva
  renderiza Blade y comprueba carga cero/única y diferida según la página.
- **22 pruebas Node**, todas correctas: 15 de cámara/arranque y 7 de estilos.
  La regresión ejecuta el cuerpo real de app.js con un namespace ESM nativo y
  comprueba que se alcanzan Alpine/tema y que las funciones siguen congeladas.
- Vite build, Pint y diff check correctos; assets versionados regenerados.
- Herd real: tema en landing, paso al login, cambio de tema y regreso a landing
  con persistencia, sin nuevos errores de JavaScript. Sin introducir contraseñas.
- Navegador con Blade real y usuario sintético no persistido: SCADA, Resumen,
  Comparación, Hortalizas, Historial y Perfil; cambio de tema y apertura de
  Perfil/Cerrar sesión en cada vista, tanto con Vite ESM nativo como con build.
  Cierre simulado por POST y tema posterior en landing correctos en ambos modos.
- Los snapshots usaron lecturas Core; su router interceptó las mutaciones y el
  logout, por lo que no inició/cerró sesiones reales ni ejecutó controles físicos.
  El flujo autenticado de navegador no se hizo con las credenciales del usuario.

Capturas y lista de 14 comprobaciones en `.artifacts/web-ui-20261026/`, fuera de
los repositorios. Los servidores PHP/Vite usados para QA son temporales, con hot
file privado; no sustituyen el servidor de desarrollo de Herd. Sin cambios de
esquema ni de cuentas/datos del cultivo, sin push y con #27 pausada para revisión
de interfaces.
