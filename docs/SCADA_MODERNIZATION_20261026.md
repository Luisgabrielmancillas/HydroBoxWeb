# Interfaz SCADA modernizada — 2026-10-26

El usuario proporcionó `HydroBox-SCADA-Modernized-main.zip` para sustituir
la presentación del SCADA conservando sus funciones. La maqueta se adaptó a
Blade/Tailwind y al layout autenticado existente; no se ejecutó como aplicación
independiente ni se añadieron dependencias, traducción, cuentas o servicios.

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
