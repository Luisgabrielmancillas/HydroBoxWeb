# Datos y landing para la presentación — 2026-10-26

## ORP del Resumen — corrección posterior

La barra del promedio y la serie temporal buscaban `ce`, aunque tanto Core como
el adapter legacy presentan ese sensor con la clave `orp`. Corregidas ambas
referencias en la vista; API, datos y unidades permanecen intactos.
Regresión ejecuta las funciones reales del gráfico con el contrato `orp` y
comprueba carga inicial/actualización (incluido cero válido), en ambos temas:
dos fallos antes del cambio, dos PASS después. `npm run test:dashboard` añadido
a CI y verificador local. Prueba Laravel de carga de Chart.js PASS/5aserciones.
Blade real, usuario QA no persistido, lecturas existentes de MariaDB y servidor
localhost de solo GET: barra y línea ORP visibles, sin errores de consola.
Evidencia privada `dashboard-orp-fixed.png`; servidor y pestaña QA cerrados.
Sin escrituras a la DB, hardware ni push.

## Guía anterior recuperada y degradados — última revisión

A petición del usuario se recuperó la «Guía de cultivo por especie» anterior
al rediseño del catálogo, inmediatamente después de los rangos de la hortaliza
seleccionada. Conserva seis tarjetas con etiquetas y referencias orientativas;
pH/temperatura/ORP proceden de la configuración actual. Los tiempos se presentan
como orientativos y nutrientes remite al plan de cultivo, sin imponer una dosis
semanal. Se recuperó el enlace Guía de cultivo en la navegación.
Los fondos ahora tienen degradados diagonales suaves en tonos esmeralda/cielo,
adaptados al tema oscuro, alternando bloques y conservando sus divisores.
Build, siete pruebas de estilos, render landing y Pint/diff PASS. Herd claro/
oscuro y390px: seis tarjetas, una columna móvil, sin overflow/enlaces rotos ni
errores de consola. Capturas landing-guide-gradients-{dark,light}.png privadas.
Sin DB, hardware, cambios en los videos o push.

## Ajuste visual posterior solicitado por el usuario

Se retiró la sección «Hortalizas del catálogo», sus enlaces de navegación y
la preparación de datos exclusiva de esa sección. El CTA del hero lleva ahora
a Arquitectura. Los rangos del cultivo seleccionado permanecen.
Cada bloque después del hero tiene un divisor superior y alterna entre fondo
blanco/gris suave en claro y slate950/slate900 en oscuro; el footer también
marca su límite. Los videos permanecen intactos.
Build, siete comprobaciones existentes de estilos, prueba de renderizado de
landing, Pint/sintaxis/diff PASS. Herd real en ambos temas y 390px: sin enlaces
internos rotos, sin desbordamiento, videos16:9 sin error y catálogo ausente.
Capturas `landing-sections-dark.png` y `landing-sections-light.png` en la carpeta
privada de evidencias citada abajo. Sin nuevas escrituras a la DB ni push.

El resto de este documento registra el bloque inicial, anterior a este ajuste.

Petición del usuario: terminar la revisión visual de las tres aplicaciones con
datos locales ilustrativos y videos del invernadero/servidor en la landing.
No reanuda el bloque Desktop/offline de #27 ni adelanta A19–A21.

## Base local existente

Se conservó la misma MariaDB Docker `hydrobox-mariadb-dev`, base `hydrobox`,
Core10 sin prefijo y autenticación Laravel `web_*`. Sin reset, migraciones,
cuentas nuevas ni cambios de cultivo seleccionado. Respaldo completo previo:
`../.artifacts/presentation-demo-20261026/hydrobox-before-presentation.sql`
(privado, fuera del repositorio; no publicar su contenido).

`PresentationDemoSeeder` se ejecutó expresamente contra esa DB DEV y añadió:

| Información sintética | Filas añadidas |
| --- | ---: |
| Capturas, para los seis cultivos | 2 663 |
| Valores de los seis sensores | 15 978 |
| Automatizaciones DEMO pausadas | 4 |
| Reglas inteligentes DEMO pausadas | 3 |
| Registros ilustrativos de automatización, `skipped` | 10 |

Las mediciones cubren aproximadamente 31 días cada dos horas y seis horas
recientes cada cinco minutos. El cultivo activo conserva el dato más reciente;
solo las capturas compatibles con el inicio del ciclo se vinculan a él.
Origen explícito `presentation_demo`, UUID determinista por cultivo/fecha.
No representan lecturas del equipo ni resultados agronómicos.

Las definiciones se identifican por `DEMO · ` y UUID reservado
`00000027-0000-4026-8026-*`. Permanecen deshabilitadas, sin próxima ejecución.
Su historial dice expresamente que no hubo envío ni ejecución física.
No se insertaron commands, outbox, solicitudes/aplicaciones de nutrientes ni
estados de actuadores. Cuentas, membresías y ciclos existentes se conservaron.

La ejecución exige entorno `local`, MariaDB localhost, base `hydrobox`, Core10
y MQTT v1 deshabilitado. No está conectada al seeder predeterminado.
Repetirla con el mismo instante no duplica filas; una ejecución posterior
añade los puntos temporales nuevos y conserva los anteriores.
Rechaza una definición DEMO que haya sido habilitada o renombrada.

Para refrescar los valores sintéticos justo antes de presentar, desde Web:

```powershell
php artisan db:seed --class=PresentationDemoSeeder
```

No usar `migrate:fresh`, `db:wipe` ni el seeder general sobre esta base.
No se instala un simulador continuo: los datos envejecen normalmente y las
indicaciones de conexión/frescura de la aplicación conservan su significado.
Los clientes que consultan este backend local reciben los mismos registros;
una APK de demostración aislada no cambia por modificar MariaDB.

## Landing

- Arquitectura usa `public/videos/Invernadero.mp4` y, justo después, la sección
  Servidor usa `public/videos/Servidor.mp4`. Respetar mayúsculas en Linux.
- Ambos videos originales: 1280 × 720, unos 10 segundos; reproducción muda,
  automática, en bucle y dentro de la página, controles para pausar y descarga
  alternativa. Contenedor 16:9, sin recortar contenido; metadatos precargados.
- La reproducción automática puede pausarse fuera de pantalla según el navegador.
- Servidor: Dell Vostro470, i7-3770, 16GB, SSD480GB; Proxmox y VM Debian13,
  4vCPU/6GB/120GB. Infraestructura base preparada; despliegue de servicios
  e integración de campo todavía pendientes.
- Texto actualizado al proyecto en integración para piloto. Rangos y seis
  hortalizas proceden del catálogo, identificados como referencias de
  configuración. Se retiraron promesas de cosecha y horarios/dosis fijos.

## Verificación

- 612 pruebas Laravel / 4 977 aserciones, 22 pruebas frontend, Vite y Pint PASS.
- MariaDB real: segunda invocación al mismo instante idempotente, cuentas/
  membresías/ciclos/estados físicos intactos y sin nuevas órdenes.
- Dashboard: 20 puntos de gráfica; Historial del cultivo activo: 327 capturas
  del periodo mensual. Blade real con usuario de QA no persistido, solo GET;
  gráficas renderizadas y sin errores de consola.
- Herd real: videos reproducidos, temas claro/oscuro, controles y proporción
  16:9. Sin desbordamiento horizontal a 320/390/768/1366px.
- Evidencias privadas en `../.artifacts/presentation-demo-20261026/`.

Sin push, deployment, pruebas físicas ni cambios en Mobile/Desktop funcional.
