# HydroBox Web/Backend

Aplicación Laravel de HydroBox para operación web, visualización y gestión. El
repositorio conserva todavía el esquema y los contratos Web/Mobile legacy; no
es aún la API central v1 ni comparte automáticamente el esquema Core v3 del
Desktop.

## Stack verificado

- PHP `^8.2` y Laravel `^12`.
- Blade, Tailwind CSS, Alpine y Vite.
- Pest/PHPUnit para pruebas con SQLite en memoria.
- Composer y npm con locks versionados.

El baseline de 2026-09-06 se verificó con PHP 8.3.32, Composer 2.10.2,
Node 26.5.0 y npm 11.17.0. `package.json` acepta Node `>=22.12.0` o
`^20.19.0`.

## Preparación local

1. Copiar `.env.example` a `.env`.
2. Generar una clave local con `php artisan key:generate`.
3. Sustituir cada marcador `<secret>` con una credencial local; nunca
   versionarla.
4. Instalar los locks con `composer install` y `npm ci`.

No ejecutar `php artisan migrate` sobre una base compartida o desconocida. Las
23 migraciones actuales describen el esquema Web legacy y dos endpoints aún
dependen de procedimientos almacenados que no están versionados en este repo.

## Verificación reproducible

Desde PowerShell:

```powershell
.\scripts\verify-web.ps1
```

Si PHP, Composer o npm no están en `PATH`, indicar sus ejecutables:

```powershell
.\scripts\verify-web.ps1 `
  -PhpPath 'C:\ruta\a\php.exe' `
  -ComposerPath 'C:\ruta\a\composer.phar' `
  -NpmPath 'C:\ruta\a\npm.cmd'
```

El script valida manifests/plataforma, instala exactamente los locks, revisa
sintaxis PHP, ejecuta Pest sobre SQLite en memoria y compila los assets. Para
una repetición rápida con dependencias presentes, usar `-SkipInstall`.

Consulta [docs/WEB_BASELINE.md](docs/WEB_BASELINE.md) para el inventario,
límites conocidos y la transición planificada. La continuidad global del
proyecto está en `../Desktop/docs/project/`.

## API central v1 aceptada como diseño

WB-002 definió una superficie aditiva `/api/v1`; la implementación incremental
no retira las rutas legacy. Consultar:

- [diseño funcional](docs/API_V1_DESIGN.md);
- [modelo de seguridad](docs/API_SECURITY.md);
- [OpenAPI 3.1](docs/api/openapi.json);
- [ejemplos contractuales](docs/api/examples/).

El diseño WB-002 fue **ACCEPTED** el 2026-09-06. `WB-003` implementa la
superficie por vertical slices y ya incorpora los cinco endpoints de catálogos.
Los schemas específicos de sync se definirán en HD-012 y el bootstrap de
credenciales Edge en la fase de seguridad del servidor.

La implementación incremental continúa en `WB-003` ([GitHub #5](https://github.com/Luisgabrielmancillas/HydroBoxWeb/issues/5)).
Core v3 se consume mediante una conexión `hydrobox_core`; sus tablas siguen
siendo propiedad de los scripts SQL del repo Desktop y no se duplican como
migrations Laravel.

El estado y siguiente slice de WB-003 están en
[docs/WB_003_IMPLEMENTATION.md](docs/WB_003_IMPLEMENTATION.md).
