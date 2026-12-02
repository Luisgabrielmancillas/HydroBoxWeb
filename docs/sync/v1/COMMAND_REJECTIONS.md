# Pre-dispatch command rejections

Local implementation, 2026-10-25. Accepted under Desktop DEC-096/#27.
No deployment or persistent migration has been performed.

The existing Edge-authenticated `POST /api/v1/sites/{site_key}/sync/events`
accepts `command.rejected`. Its closed five-field payload is documented in
OpenAPI and mirrored golden fixtures. The original nine payloads are unchanged.
The receiver requires the original central reversible command and its immutable
site/device/actuator/authority snapshot. It never checks today's authority head
to reinterpret a historical decision. Correlation identifies that command;
causation is null; decision time equals event time and cannot precede the request
or, for expiration, its original expiry.

`authority_conflict` projects pending/sent to failed with
`CONTROL_AUTHORITY_CONFLICT`; `message_expired` projects to expired with
`COMMAND_EXPIRED_BEFORE_DISPATCH`. Physical acceptance/completion contradicts a
pre-dispatch rejection. Existing terminal causes/times are preserved. Domain
projection, event and receipt commit together; infrastructure errors roll back.
Command evidence locks its original command row before insertion so concurrent
batches cannot independently decide its lifecycle. Duplicate responses retain
the original receipt without applying the result again.

This event does not send MQTT or create commands, and does not change desired
state, reported state, availability, sent_at or acknowledged_at. No physical ACK,
uptime, human author or current authorization is fabricated.

Requires canonical Core10 from Desktop/database, including explicit
`010_command_rejections.sql` on an existing Core9 database. Core10 has the same
34 tables and one view; only the event/aggregate CHECK is extended. Install and
verify the compatible schema and receiver before enabling an Edge producer.
No fallback to command.failed is valid against an older receiver.

Tests: shared PHP/Python positive/negative fixtures, existing Sync regressions,
route identity/scope, original snapshots/time, physical contradictions, terminal
preservation, duplicates and infrastructure rollback. Three additional canonical
MariaDB cases cover projection/response-loss retries and real rollback. Fresh10
and upgrade from the actual old v9 CHECK are tested by Desktop's temporary DB
verifier. The next Desktop checkpoint implements durable production/recovery in
the existing inbox/outbox/Sync. The shared Laravel harness now checks the central
failed state after a pre-dispatch rejection, then loss of response/restart and
the exact duplicate event with no second projection. Its snapshot is test-only,
not another HTTP operation. No writer, timer, offline WRITE or physical v2 handoff
is activated. Deployment still requires the compatible receiver/Core10 first.
