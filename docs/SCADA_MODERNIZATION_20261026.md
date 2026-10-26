# Interfaz SCADA modernizada — 2026-10-26

El usuario proporcionó `HydroBox-SCADA-Modernized-main.zip` para sustituir
la presentación del SCADA conservando sus funciones. La maqueta se adaptó a
Blade/Tailwind y al layout autenticado existente; no se ejecutó como aplicación
independiente ni se añadieron dependencias, traducción, cuentas o servicios.

## Corrección actual de recortes, distribución y feedback

Revisión de alineación posterior (2026-10-26): depósitos/peristálticas bajados
15–16 px y puertos corregidos según las ilustraciones actuales. Las entradas
horizontales quedaban invisibles por el filtro SVG con bounding box de altura
cero; `controlShadow` ahora usa `userSpaceOnUse`. El depósito de agua se mueve
40 px a la izquierda y los dos recorridos hidráulicos recalculan su unión a las
boquillas usando la posición del recurso. Se retiran las dos flechas azules
ascendentes, conservando la animación de flujo del encendido confirmado.
Build, 9 pruebas SCADA/112 aserciones y 30 pruebas frontend relacionadas pasan.
Revisión en ambos temas y 1920/1366/768/390 px sin desbordamiento; cinco uniones
dibujadas y recursos completos. Evidencias privadas en
`.artifacts/scada-alignment-20261026/`. Sin nuevas imágenes, DBwrites ni hardware.

El usuario señaló halos y fondos blancos mal recortados en el tema oscuro.
Se regeneraron con imagegen once componentes con transparencia real:
`fan`, `lamp`, `nft-rack`, `reservoir`, `peristaltic-fg`, `peristaltic-fb`,
`peristaltic-fm`, `tank-fg`, `tank-fb`, `tank-fm` y `water-pump`.
Cada SVG mantiene su ruta pública y contiene ahora un WebP con canal alfa
idéntico al PNG generado; no se simula transparencia mezclando con el fondo.
Los [prompts y la procedencia de los recursos](SCADA_ASSET_PROMPTS_20261026.md)
quedan documentados junto a esta implementación.

La distribución actual tiene dos columnas: variables y **SCADA**. Se retiró
la columna derecha de actuadores. El visor de cámara pertenece al panel SCADA,
acoplado dentro del área central en escritorio y colocado después del lienzo
cuando el ancho no permite mantenerlo sin invadir componentes.

Seleccionar un componente abre sus detalles en un diálogo nativo, con los
controles existentes y sus valores deseado/reportado/disponibilidad. Los usuarios
de consulta pueden inspeccionar detalles, pero las acciones físicas continúan
deshabilitadas y protegidas por los permisos existentes. La dosificación mantiene
sus rutas, límites y UUID; no aparece otro scheduler, escritor ni cola.

Ventilador y peristálticas vibran, el circuito de agua muestra flujo y la lámpara
brilla solamente cuando `reported_state=1` y la disponibilidad es `online` o
`legacy`. Apagado, estado desconocido, desconexión o dato desactualizado detienen
el movimiento. Una orden distinta de lo reportado se identifica como **Pendiente**;
el clic o un HTTP202 no fabrican confirmación física. `prefers-reduced-motion`
desactiva el movimiento conservando texto y estados visibles.

Pruebas: suite completa **615 pruebas Laravel / 5002 aserciones**. Tras el último
ajuste se repitió la focal SCADA (**9 pruebas / 112 aserciones**) y pasaron
**32 pruebas frontend** en total (23 de cámara/arranque/SCADA, 7 de estilos y 2
de gráficas). Vite y Pint sobre el PHP modificado también pasan. La revisión
Pint global detecta diferencias de formato en archivos ajenos a este cambio;
no se reformatea esa superficie durante la corrección visual del SCADA.
Se verificaron estados ON, OFF y pendientes con fixtures: solo ON disponible
activa las animaciones. La cámara no invade el depósito y no hay desbordamiento
horizontal a 1920, 1366, 768 y 390 px; los recursos cargan en ambos temas.
En dosificación, los rechazos se muestran dentro del modal, Tab/Shift+Tab
conservan el foco dentro de los controles visibles y Escape devuelve el foco
al componente. También se verificaron una solicitud aceptada simulada y los
seis controles deshabilitados para un usuario de consulta.
Evidencias privadas: `.artifacts/scada-cleanup-20261026/` contiene capturas
`scada-dark.png`/`scada-light.png`, verificaciones UI/alfa y originales generados.
La revisión UI usa Blade real, lecturas existentes de MariaDB y usuarios QA no
persistidos; los POST se interceptan con respuestas simuladas. No hay órdenes
físicas ni escrituras en la base del usuario. Desktop/offline y #27 permanecen
pausados en su checkpoint; no se adelanta A19–A21 ni se autoriza push/despliegue.

Los apartados siguientes registran la primera integración, anterior a esta
corrección, y conservan sus evidencias históricas.

## Presentación e integración

- Panel izquierdo con las seis variables, rangos, estados alto/bajo/límite/
  normal/sin datos y fecha real de captura. El mismo parcial `/scada/block`
  se consulta cada10s y sincroniza etiquetas, cultivo y conteo de alertas.
- Diagrama con el rack NFT, depósito, tres nutrientes/peristálticas, ventilador,
  lámpara, cámara, Jetson y Arduino del diseño suministrado. Cableado adaptado
  de su algoritmo de posiciones; solo el lienzo se escala, los controles y
  textos laterales conservan un tamaño de uso normal.
- Panel de control conectado a las mismas rutas, UUIDs, CSRF y permisos. Botones
  del diagrama delegan al único control existente, sin otro escritor/poller.
  Solo el administrador opera actuadores; consulta mantiene botones deshabilitados.
- Estados deseado, reportado y disponibilidad separados. Una respuesta202 no
  pinta el equipo como encendido ni produce ACK. La maqueta contenía valores y
  mensajes «Arduino conectado»/«Lectura serial activa» que no se trasladaron.
  Sin evidencia se muestra «Sin dato»/«Equipo: sin confirmar».
- Lámpara usa `led_lamp` si aparece en el catálogo Core; mantiene `light` para
  el adaptador legacy y snapshots que lo exponen. No cambia el contrato servidor.
- Dosificación mantiene el modal y las rutas existentes, límite10ml y solicitud
  pendiente Core. Entrada decimal se conserva para Core; legacy conserva su
  interpretación entera. Se retira el próximo lunes ficticio: la pestaña
  automática informa que la programación pertenece a las automatizaciones.
  Esto no implementa la paridad A19–A21 ni añade un scheduler.
- Cámara conserva el mismo visor WebRTC/WHEP, membresía/permiso, validación de
  origen, token confinado, vencimiento y limpieza de la sesión del visor.
  Abrir el acceso Cámara desplaza al visor; conectar requiere su botón y la
  configuración real existente. No se configura ni prueba hardware real.
- Navbar original: perfil/logout, avisos y tema permanecen. CSS encapsulado
  bajo `.hb-scada`, compatible claro/oscuro y móvil. La vista móvil ya puede
  consultar paneles y acceder a controles legibles; no se reduce toda la página
  a un lienzo de1850px como en la maqueta.

## Recursos

Imágenes suministradas en `public/images/scada-modern/`, solo las14 utilizadas.
SVG revisados sin scripts, foreignObject, eventos ni referencias externas;
se conservan las imágenes PNG embebidas de los originales. No se copiaron el
HTML shell, el JS de demostración, el nombre/idioma del usuario de ejemplo ni
las imágenes alternativas sin uso. Los recursos anteriores compartidos siguen
disponibles para otras vistas; el SCADA ya no usa sus fondos o coordenadas.

## Verificación

- Laravel completo: **614 pruebas, 4995 aserciones PASS**. Incluye snapshots,
  cero válido/ausencia, separación de estados, permisos y mutaciones existentes;
  nuevas comprobaciones de controles deshabilitados y clave de lámpara Core.
- Frontend: **24 pruebas PASS** (15 cámara/arranque,7 estilos,2 gráficas).
  Vite y Pint/diff PASS. JS de cámara real conserva sus regresiones de origen
  adversarial, cierre durante negociación y LIVE solo al reproducir.
- Navegador sobre Blade real, snapshots existentes de MariaDB de solo lectura y
  usuario QA no persistido. Mutaciones interceptadas por un router de localhost:
  dosis2.5ml y toggles fan/led_lamp producen los payloads esperados con UUID,
  sin cambiar estados reportados;11ml se rechaza antes del envío. Vista de
  consulta bloquea los seis controles y sus accesos del diagrama.
- 1920/1366/768/390px: sin overflow, seis variables, diez trazos de cableado e
  imágenes completas. Temas claro/oscuro sin errores de consola.
- Evidencias privadas: `../.artifacts/scada-redesign-20261026/`, incluidas
  capturas `scada-light.png`, `scada-dark.png` y matriz `responsive.json`.
  Servidor/pestaña QA cerrados y viewport/tema originales restaurados.

Sin escrituras en MariaDB del usuario, comandos físicos, despliegue ni push.
Desktop/offline permanece en su checkpoint pausado; no se adelantó A19–A21.
