# Auditoría frontend — SEC-WEB-01

## Resultado histórico confirmado

Push autorizado `4f24b43`; CI `38106924831`: **backend SUCCESS / frontend
FAILURE en npm audit**. Laravel 223/2440 assertions pasa; build y pruebas
JavaScript remotas quedaron skipped por el gate. No llamar a este run verde
ni actualizar aún el pin Web de la CI transversal.

El lock publicado contenía concurrently 9.2.4 → shell-quote 1.9.0 y source-map-js
1.2.1. Se actualizaron en `20f6f97` solo concurrently 9.2.5 → shell-quote 1.12.0 y
source-map-js 1.2.2, dentro de los rangos existentes. No package.json/Composer,
API, DB, CSS fuente ni upgrade mayor. Assets recompilados idénticos.
Commit publicado con autorización; repetición `38107523680`: backend SUCCESS,
frontend audit FAILURE con las 7 entradas restantes; no error nuevo de cámara.

Los avisos corregidos son [shell-quote](https://github.com/advisories/GHSA-pqg4-j6r4-53mv)
(parche >=1.11.0) y [source-map-js](https://github.com/advisories/GHSA-68fv-2mgg-jv7q)
(parche 1.2.2). No se demostró explotación en HydroBox; son hallazgos del árbol
de herramientas de desarrollo/build, no prueba de inyección o DoS reales.

## Bloqueo histórico de Tailwind 3

Tras el ajuste, `npm audit --audit-level=high --omit=optional` todavía falla:
**7 entradas (5 high, 2 moderate)**. Son entradas propagadas por dependencias,
no siete exploits independientes:

- Tailwind 3.4.18 → chokidar/micromatch/fast-glob → braces 3.0.3:
  [GHSA-vfj7-8cjw-p6xm](https://github.com/advisories/GHSA-vfj7-8cjw-p6xm)
  afecta <=3.0.3 y no lista versión corregida en la consulta del 10 de octubre.
- Tailwind/postcss-nested → postcss-selector-parser 6.1.4:
  [GHSA-rj75-hqrm-r3gf](https://github.com/advisories/GHSA-rj75-hqrm-r3gf),
  corregido en 7.1.6, fuera del major declarado por consumidores actuales.

npm sugiere `audit fix --force` con Tailwind 4.3.3. **No se ejecutó**: es cambio
incompatible de la herramienta que genera la UI, no un parche incidental de
cámara. Tampoco se deshabilitaron audit, dependencias dev, ni el umbral CI.
Vite actualmente usa PostCSS/Tailwind 3; declarar @tailwindcss/vite 4 no prueba
que esté en uso, pues no está registrado en vite.config.js.

## Verificación y siguiente corte

Build y 13/13 pruebas de cámara locales pasan tras el lock compatible; CSS/JS
y manifest conservan los mismos hashes. Node/API/contratos cámara no cambiaron.
La verificación reproducible del lock y el resultado audit deben acompañar
su publicación autorizada, sin prometer CI frontend verde por este parche.

Auditar/diseñar retirada de la cadena vulnerable o migración Tailwind 4 como
slice propietario independiente: revisar PostCSS/plugins/forms/config,
equivalencia visual de las páginas y criterio de rollback. La implementación
mayor requiere confirmar ese alcance; no usar overrides mayores ciegos ni
presentar un árbol omitido de npm audit como remediación. Piloto sigue gated.
El usuario aceptó DEC-081. `c5c7b8d` fue publicado con autorización y el run
`38115890458` terminó SUCCESS: backend Composer audit sin avisos y 223 Laravel
(2440 assertions); frontend npm audit 0, build, 13 Node cámara y 7 Node estilos.
`FRONTEND_TAILWIND4_IMPLEMENTATION.md` registra el módulo y QA sintética.
SEC-WEB-01 queda resuelto a nivel build/CI para este commit; no es garantía de
seguridad futura/integral, acceptance física ni spine nuevo ya verificado.
No borrar la evidencia histórica ni confundir el probe con acceptance física.
