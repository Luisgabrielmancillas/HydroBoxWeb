# HydroBox Web/Backend — Continuidad para agentes

Este repositorio es una de las tres aplicaciones principales de HydroBox. Cuando se trabaja desde el workspace completo, la documentación canónica está en `../Desktop/docs/project/`; comenzar por `CURRENT_STATE.md`, `DECISIONS.md`, `ROADMAP.md` y `ARCHITECTURE.md`, y usar `PROJECT_CONTEXT.md` para contexto amplio.

## Inicio de sesión

1. Ejecutar `git status --short`, `git branch --show-current` y `git log -5 --oneline --decorate`.
2. Preservar cambios locales y contrastar documentación con código real.
3. Confirmar el alcance antes de modificar migraciones, API, MQTT o autenticación.
4. Actualizar el estado canónico del Desktop al cerrar una etapa del proyecto compartido.

## Stack real auditado

- PHP `^8.2`, Laravel `^12`, Blade, Tailwind, Alpine y Vite.
- Sanctum, Chatify, Google Translate, DomPDF y `php-mqtt/client` están declarados.
- Pest/PHPUnit en `tests/`; scripts Composer `dev` y `test`; scripts npm `dev` y `build`.
- Modelos y 23 migraciones actuales usan esquema legacy (`actuadores`, `sensores`, `config_sensores`, `registro_mediciones`, `seleccion_hortalizas`, etc.).
- Hay rutas API y MQTT actuales, pero son **TRANSITIONAL**; no representan todavía la API central v1 ni DB v2.
- El checkout auditado no contiene `.env.example`, `vendor/` ni `node_modules/`.

## Reglas específicas

- Mobile depende hoy de estas rutas: no cambiar contratos silenciosamente. Diseñar/versionar la transición junto con Mobile.
- La arquitectura objetivo es API central autenticada/autorizada; clientes no acceden directamente a MariaDB.
- No asumir que las rutas API actuales están protegidas: `routes/api.php` no muestra middleware auth en la auditoría actual.
- No ejecutar migraciones contra una DB compartida/desconocida. No adaptar aún el esquema legacy a DB v2 sin diseño y tarea explícita.
- MQTT directo desde Web es transicional; comandos futuros requieren IDs, expiration, deduplicación y ACK real.
- No crear un cuarto repo API por defecto; la ubicación definitiva de API dentro de este backend sigue **PROPOSED**.
- No leer/publicar `.env`, tokens, passwords o claves. Usar placeholders abstractos.

## Flujo y verificación

```text
AUDIT → DESIGN → IMPLEMENT → TEST → VERIFY → COMMIT → PUSH only with approval
```

Después de disponer de dependencias y cuando el alcance lo permita, ejecutar tests Laravel y build frontend relevantes. Revisar `git diff --check`, diff completo y staging explícito. No hacer commit/push sin autorización.
