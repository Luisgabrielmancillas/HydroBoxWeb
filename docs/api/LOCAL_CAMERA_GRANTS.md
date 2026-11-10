# Local camera grants v1 — opt-in provider

Prepared for Desktop/Jetson #27; no deployment or MEDIA2 consumer yet.
`HYDROBOX_CAMERA_LOCAL_ENABLED=false` by default. Does not require a relay,
mint WHEP sessions, publish MQTT, open a device or alter any database schema.

POST `/api/v1/sites/{site_key}/camera-local/grants`: JSON exactly
`{device_key: string, challenge: 64 lowercase hex characters}`. Human Sanctum
login, camera:read, active role/account/site membership and original refresh
family required. Site/device must match server Core bindings. Response201/data:
v1, transport unix-local, site_key, device_key, challenge, opaque grant, expires_at.
Maximum grant lifetime300s, bounded by family expiry; this is not an offline lease.

POST `/api/v1/sites/{site_key}/camera-local/verify`: JSON exactly
`{device_key, challenge, grant}`. Authenticated by the encrypted proof, not a
human bearer. It returns v1/scope camera.local.read/site_key/device_key and
valid_for_ms<=1000. Rechecks current family/access-token scope and expiry,
user/role/membership, purpose and bindings each time. Same-family refresh is
allowed; logout/revocation denies that family without affecting another login.
HTTPverify is rate-limited600/min/IP (up to four viewers renewing every500ms).

Both request shapes are closed, JSON-only, max4096 bytes; grant max3072 bytes.
Success responses no-store. Public validation/decryption errors contain no input,
grant, identity or chained decryption exception. No token in URL or persistence.
Laravel Crypt uses the existing APP_KEY; never copy that key to Jetson.

The camera consumer MUST own the challenge, tie it to the original peer/channel/
boot, consume it once and retire it at EOF. This API is intentionally stateless:
it does NOT alone prevent replay on a consumer that ignores those obligations.
Consumer must measure each <=1s lease from the START of HTTPS verification,
subtract I/O, stop on error, use verified TLS/origin/no redirects, and never send
the human login bearer to camera. MEDIA2/Home implementation and acceptance are
still pending. Recovery watch1 remains independent and unchanged.
