# Timed calendar intent facts v3

Explicit `hydrobox.local-command-registration.v3` on the existing authenticated
Edge `sync/local-commands` route. V1/v2 retain their closed shapes. This variant
records `run_for` history for fan/water_pump/led_lamp, with `duration_ms` instead
of `target_state`: a strict integer multiple of1000 within1000..86400000.
The original calendar uses whole seconds. No rounding, dosing-pump conversion or
calibration is implied; physical capability limits remain separate.

Actor, original authority, UTC6 schedule/admission, rule version/hash, physical
session and deterministic command/occurrence identities remain mandatory. UUIDs
do not change with duration or contract version. A conflicting body for an old
UUID is rejected, never used to rewrite history.

The same repository transaction imports the pending command, immutable receipt
and historical occurrence using existing Core11 duration columns. No Core SQL
migration, MQTT dispatch, catch-up order, actuator state change or physical ACK
is produced. Duplicate facts preserve their original receipt beyond the age
window. Original authority is checked, never replaced with today's head.

Edge physical admission/arbitration for timed calendars remains pending. This
provider represents historical facts only. It does not activate a runner, real
hardware or dosing. See Desktop `DESKTOP_TIMED_CALENDAR_FACT_SYNC.md` and canonical
`CURRENT_STATE.md` for exact verification/publication status and pending policy.

## Verified local checkpoint — 2026-11-05

Laravel679 tests /5621 assertions PASS36.17s. Canonical MariaDB Windows11 /109
PASS13.71s, Linux full profile50 /362 PASS277.00s, including actual concurrent
v2/v3 admissions and rollback. PHP formatting passed. Edge734 enumerated tests
per platform PASS (Windows55 skips, Linux9);17 mirror checks and13 existing pin
checks PASS. No persistent DB or hardware was used. Publish this provider before
pinning the Edge consumer. Its physical timed-calendar policy remains pending.
