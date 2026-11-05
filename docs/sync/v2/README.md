# Sync batch v2 — calendar omission history

The existing POST /api/v1/sites/{site_key}/sync/events accepts explicit integer
batch payload_version2 with the same Edge principal, sync:write scope, site/device
binding and per-event receipts. Batch1 remains closed and unchanged; no downgrade.
Batch2 retains four fields and UUID5/NAMESPACE_URL over
hydrobox-sync-batch-v2:{device_key}:{comma-separated ordered event UUIDs}.
Existing event UUIDs, receipt identities and validators remain unchanged.

## Explicit omission event versions

- automation.occurrence_omitted, event payload_version1: closed13-field set_state
  omission with original winning command/authority. Schema in
  ../automation-omission/v1/contract.schema.json.
- Same event type, event payload_version2: original run_for omitted by OFF or
  redundant duration, or a duration/mixed activation conflict without winner. A conflict carries
  one incompatible original witness and correlation_uuid NULL. DEC-101 adds
  closed ON1/run_for variants with an opposite-type witness; no fake duration. Other omissions
  retain the original winning command correlation. See
  ../automation-omission/v2/README.md and its closed schema/golden fixtures.

Both aggregate on automation_execution and use original decided_at, null
causation and stable automation-omission:{execution_uuid} in the existing
site/device event UUID namespace. An edit changes content, never identity.
The envelope version is distinct from its events' payload versions.

## Storage and evidence

Core11/migration011 supports batch2 and event omission1. Core12/migration012 adds
ONLY the event-version CHECK needed for omission2; other event types still require
version1. No table or column is added. Explicitly deploy compatible Core before
publishing payload2; no automatic migration of a persistent database.

A winning omission binds original canonical registration/hash, occurrence and
automatic authority. A conflict has no winner/command/physical authority to invent;
it retains device-declared original versions/hashes/actions and an incompatible
peer (different duration or opposite indefinite/timed type). Core checks known identities/version ceilings and authenticated scope;
it does not archive every prior definition and cannot rehash one it never retained.
Current edited/paused/deleted actions never reinterpret original historical facts.

Only skipped executions are inserted with original action/duration and reason,
no own command or physical ACK. Payload, receipt and projection commit atomically.
Existing history is not adopted or rewritten. Identical retries return the original
receipt before the age window; unexpected database failure rolls back the whole
batch. No desired/reported state, MQTT outbox or catch-up command is created.
The existing execution history projection exposes reason and original duration.

## Verified local provider checkpoint — 2026-11-05

Core12 SQL source: Desktop b1554ed7a082c5a6f1bd139897a1566a0bce08fd; actual CI
and publication state in canonical Desktop/docs/project/CURRENT_STATE.md.
25 Core12 fresh/upgrade11 checks, legacy chains27/35/24 and local registration45
passed on owned ephemeral MariaDB. Laravel700/6136 assertions PASS39.78s;
MariaDBWindows14 new/159 PASS13.07s; Linux full64/521 PASS410.94s with actual
concurrent overlapping batches and rollback, unchanged limits. Pint and mirrored
contracts passed; Mobile28 operations unchanged. No persistent DB or hardware.

Publish/verify provider before pinning the Desktop consumer. The state-omission
producer already exists; timed/conflict producer, run_for admission, runner and
physical acceptance remain pending. Preparing history never enables physical I/O.

DEC-101 extension:9 valid/123 negative omission fixtures,13 golden batches;
Laravel704 and isolated WindowsMariaDB20 PASS. Original shapes/identities and
Core12 unchanged. See omission2 README and canonical CURRENT_STATE for CI.
