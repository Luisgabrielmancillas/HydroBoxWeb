# Sync batch v2 — logical calendar omission history

The existing `POST /api/v1/sites/{site_key}/sync/events` accepts an explicit
integer `payload_version: 2`, with the same Edge principal, `sync:write` scope,
site/device binding and per-event receipts. Version 1 remains closed and unchanged.
There is no downgrade. Deploy Core migration 011 explicitly before using v2;
this implementation has only been verified against disposable databases.

V2 retains the four batch fields. Its UUID is UUID5/NAMESPACE_URL over
`hydrobox-sync-batch-v2:{device_key}:{comma-separated ordered event UUIDs}`.
Existing event UUIDs and receipt identities do not change. Existing event types
are validated by the original v1 validator; the new type is
`automation.occurrence_omitted`, event `payload_version: 1`.

The closed 13-field body is specified in
`../automation-omission/v1/contract.schema.json`. The event identifies its losing
execution (`aggregate_type: automation_execution`), uses `decided_at` as its
occurrence time, correlates to the winning command and has null causation.
Its event UUID uses the existing site/device event namespace and
`automation-omission:{execution_uuid}` idempotency key.

The receiver requires the original winning calendar registration and historical
automatic authority, preserving their canonical bodies and hashes. It validates
the actuator, schedule, deterministic occurrences, winner execution linkage and
OFF/redundant-state decision. Later edits, pause, deletion, a newer authority head
or physical failure of the winner do not reinterpret this history.

Only a `skipped` losing execution is inserted, with no command or physical ACK.
Original payload, accepted receipt and projection commit atomically. A legacy
execution collision is rejected; old history is never adopted or rewritten.
Identical retries return the original receipt before the age-window check.
Unexpected database failure rolls back the whole batch. No actuator state,
MQTT outbox or catch-up command is created by an omission.

Core 11 changes only the batch-version and event-type/aggregate CHECKs. It adds
no table or column. Edge producer and automatic runtime composition remain a
separate pending step; preparing this receiver does not activate hardware.

## Verified development checkpoint — 2026-11-05

Core11 source is published as Desktop `7ed31785043ea7400a734e0939642606c636e714`;
its CI is pending, and no persistent database has been migrated. Local checks:
24 fresh/upgrade Core11,45 local registration,27 authority and35 rejection
storage checks passed on owned ephemeral MariaDB fixtures. Laravel670 tests /
5509 assertions passed; final OpenAPI/contracts36 /1406 passed. MariaDB6 new
scenarios /59 assertions passed on Windows and the full44 /298 profile passed
on Linux, including genuine concurrent overlapping batches. Pint passed.
Next: publish this provider, record exact CI, then pin it in Desktop before
publishing the envelope consumer. Edge omission producer/runtime remain pending.
