# Core v8 — historical local commands, never dispatch candidates

2026-10-24. Storage/dispatch guards are implemented. The next checkpoint also
implements the registration endpoint on the same API; see README.md. No Edge
producer, offline WRITE or deployment is activated. No persistent database or
Jetson configuration was changed.

## Canonical SQL and rollout dependency

SQL lives only in Desktop `database/core/`. Fresh install creates 31 tables and
records schema version 8 (`core-v8-local-command-receipts`). Existing v7 requires
explicit migration `008_local_command_registration.sql`; do not run fresh install
against existing data. MariaDB DDL is not atomically rollbackable; deployments
still require authorization, backup and ordered verification. No auto-migration,
schema-guessing fallback or migration on client login is added.

The guards in this Web checkpoint require Core v8 **before enabling this revision
against an existing Core database**. Do not deploy Web alone over v7. Tests use
SQLite memory or newly created disposable MariaDB containers, not the user's DB.

`actuator_commands.origin_key` defaults to `central`, preserving existing intents
and outbox data. `edge_local` marks historical locally admitted facts even if
their evidence status is still pending/sent. Origin cannot be changed after
insertion; local intent identity/parameters/times are also immutable. Evidence
may advance separately through existing Sync projection; registration is not ACK.

`local_command_registrations` holds one successful registration per command:
site/device identity, exact canonical ASCII intent body including original actor,
SHA-256 and original millisecond UTC registration time. A composite FK accepts
only an `edge_local` parent, not an existing central intent. Update/delete are
rejected. Receipt status duplicate is derived on retry, never persisted as a
second receipt. No duplicated actor/user table, fabricated Core user or secret.

Database checks enforce JSON object/size/hash, bound keys, origin and immutable
storage; they do **not** replace the versioned PHP validator, principal/site/device
authorization, age window, payload-to-command correspondence or UUID conflict
handling. Those belong to the transactional registration repository/endpoint,
now implemented. It inserts historical command + immutable registration together,
never updates desired state or appends MQTT. The Edge producer is still pending.

## No-dispatch boundaries

- Sync catch-up filters `central` before ordering/limit/cursor selection. Local
  history stays out even when pending/sent and unexpired, with or without receipt.
- Central create/retry rejects an existing local UUID even when physical fields
  match. Read/history still includes local facts.
- MQTT outbox append rejects local commands. The existing worker additionally
  refuses an accidental preexisting local outbox before publish, marking only
  that outbox terminal (`mqtt.local_command_not_dispatchable`). It never changes
  local evidence to failed/sent/expired to hide history. No auto retry of it.
- Transitional Desktop Core `list_pending_commands` filters central origin;
  history queries are not dispatch queues and remain unfiltered.

This does not authenticate old unprovenanced SQLite records, implement the Edge
producer, release dependent results, resolve remote/local arbitration, activate
camera/calendars or accept hardware. #27 remains open.
