# HD-016 — API de alertas durables

Actualizado: **2026-09-25**.

Estado: **IMPLEMENTADO / VERIFICADO / PUBLICADO**.

## Superficie implementada

- `GET /api/v1/sites/{site_key}/alerts` lista la proyección durable de Core v6,
  ordenada por actividad descendente, con cursor, límite y filtros opcionales de
  estado y severidad.
- `POST /api/v1/sites/{site_key}/alerts/{alert_uuid}/acknowledgements` exige
  `Idempotency-Key` UUID y scope `alert:acknowledge`.
- Ambos endpoints permanecen dentro de autenticación Bearer, membresía de sitio
  y autorización de roles/scopes API v1.

El ACK humano cambia `open` a `acknowledged`, registra acknowledgement/evento
inmutable y devuelve la alerta actual. No resuelve el incidente, no marca una
notificación externa como entregada y no equivale a ACK físico de Arduino.

## Identidad y seguridad

Los IDs numéricos de usuarios Laravel y Core pertenecen a namespaces distintos.
Por ello, Web persiste `actor_type=api_user`, usa el `api_uuid` autenticado como
`actor_key` y deja nulo el FK Core. Nunca copia `users.id` de Laravel como si
fuera `core_users.user_id`.

No se guardan bearer tokens, secretos ni payloads sensibles en las tablas de
alertas. Los errores públicos conservan Problem Details estable.

## Contrato Mobile

El manifiesto compartido contiene **26 operaciones** e incorpora listado y ACK
de alertas. Los archivos Web/Mobile deben permanecer byte-idénticos. Mobile usa
cache únicamente para GET y ejecuta ACK solo online.

## Evidencia

- `AlertApiTest`: listado/filtros, ACK, replay idempotente, conflictos,
  autorización y validación.
- `MobileApiConsumerContractTest`: OpenAPI, scopes, status y rutas Laravel para
  las 26 operaciones.
- Pruebas focales: **7 passed / 266 assertions**.
- Suite Web previa al manifiesto: **186 passed / 2,199 assertions**; el cambio
  posterior del manifiesto volvió a validar sus pruebas focales.
- No se ejecutaron migraciones sobre bases persistentes ni Vite; los tres
  artefactos locales `public/build` preexistentes permanecen fuera de commits.

## Cierre y límite posterior

Web `ac90b2b`–`25f7e41`, Desktop `0adcd2b`–`1efe73f` y Mobile
`378818d`–`0c8f450` están publicados. CI Desktop `36112737787` y Mobile
`36112739068` están verdes; Desktop #21 y Mobile #8 están cerradas. La
sustitución visual de las notificaciones Web legacy pertenece a WB-008.
