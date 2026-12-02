# Parche de dependencias Symfony — 2026-11-04

Al publicar Web15bfad2, CI41926530416 falló en composer audit: siete avisos
publicados2026-11-04 afectan cuatro paquetes ya instalados. Frontend SUCCESS.
No fue fallo del contrato de calendarios ni se desactivó/exceptuó la auditoría.

Cambio mínimo calculado con --minimal-changes y --with-dependencies:
- symfony/http-foundation:7.4.19→7.4.23.
- symfony/http-kernel:7.4.19→7.4.23.
- symfony/routing:7.4.18→7.4.23.
- symfony/yaml:7.4.18→7.4.23.

Cero paquetes añadidos/retirados. Composer.json y restricciones/major intactos.
Update sin scripts/plugins: no artisan, migraciones, publicación de assets,
cambios de .env, servicios o DB persistente. No despliegue por este parche.

Fuentes oficiales de las correcciones:
[HttpKernel](https://github.com/symfony/symfony/security/advisories/GHSA-wg5q-m2ww-f3c9),
[YAML](https://github.com/symfony/symfony/security/advisories/GHSA-hwfg-qwvh-2wfx).
Ambas identifican7.4.23 como versión corregida. La lista completa de siete avisos
es la salida original del audit, conservada fuera de Git en workspace
.artifacts/recovery-20261103/calendar-web-published-failure.txt.

Verificación: composer audit --locked sin avisos; composer validate --strict PASS;
631 pruebas Laravel/5159 aserciones PASS32.68s Windows/PHP8.3 con SQLite memoria,
sin skips. Diff revisado:solo referencias/versiones/fechas/source de esos cuatro
paquetes. CI propia Linux debe comprobar el nuevo SHA al publicar; no atribuir
verde anterior al lock nuevo. Logs calendar-security-*.txt junto a la evidencia
anterior. La implementación del receptor calendario se mantendrá en otra unidad.
