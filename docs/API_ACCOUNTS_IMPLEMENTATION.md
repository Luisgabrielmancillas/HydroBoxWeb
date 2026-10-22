# Human accounts — accepted lifecycle, first implementation

2026-10-21. Shared policy accepted in Desktop DEC-089. This is the first
account-lifecycle unit of B / Desktop #27, not a completed account API or Main
migration. The existing Laravel backend/authentication remains authoritative.

## Implemented

- `DELETE /profile` now deactivates (`estado=Inactivo`) instead of physically
  deleting the authenticated account. Password is checked again under lock.
  Logout occurs only after the transaction succeeds. Identity, UUID, email and
  history remain; a last-administrator rejection does not log the actor out.
- Blade rejection and suspension share `AccountLifecycleService`; rejection
  preserves the account too. Existing `UserSecurityObserver` revokes all API
  token families and closes camera grants on deactivation. This does not claim
  immediate destruction of every browser's cookie session.
- All lifecycle writes lock administrator rows in primary-key order before
  target rows. A locking read, not a repeatable-read snapshot count, checks that
  at least one active administrator remains globally and in every active site
  served by a deactivating administrator. No automatic write retries.
- The service rechecks actor state/role, disallows an administrative action on
  its own actor, and requires active membership in the configured site.
  Accounts with any foreign-site membership, including inactive memberships,
  are excluded from management lists and mutations. Unprovisioned requests
  remain available to an explicitly authorized administrator of this backend.
- Approval/activation grants the configured site's membership in the same
  authentication-DB transaction as account status. An existing membership's
  creation timestamp is retained. There is no blanket membership backfill.
  Missing site configuration gives 503; missing administrator membership gives
  403. These are configuration/authorization errors, not an empty user list.
- Confirmation copy accurately says **deactivate**, not permanently delete.
  Blade route names and CSRF/session protection remain unchanged.

The administrator fence is intentionally narrow: infrequent account lifecycle
mutations, not polling, telemetry or profile reads. It is not a distributed
coordinator or a second account store. Normal HTTP entry points use the shared
service; direct SQL, seeders, maintenance commands or arbitrary model writes are
not a supported administrative bypass. Future account API mutations must use
the same service and locking order.

## Provisioning boundary

The configured `HYDROBOX_CORE_SITE_KEY` must be explicit, and an administrator
must already have an active `api_site_memberships` row for it. No credential,
site key or identity is inferred from Core IDs or matching emails. Existing
administrators without membership now receive an explicit denial in account
management. Provisioning real identities/memberships remains an explicit
deployment operation, not a migration or an automatic grant at login.

## Verification

Local final evidence: `verify-web.ps1 -SkipInstall` PASS, 312 Laravel tests /
3041 assertions (13.00s), PHP syntax for 312 tracked plus three new files,
Pint on seven touched PHP files, frontend audit with zero vulnerabilities,
Vite build and camera/style contracts, unchanged locks and Mobile manifest.
The isolated MariaDB run passed 3 tests /22 assertions (3.04s); both concurrent
cases observed an InnoDB lock wait, and the owned temporary container was
removed. One existing crop-view test initially lacked explicit administrator
membership and correctly received 403; its fixture was provisioned explicitly,
not the permission guard relaxed. Remote CI for this code is pending push.

- Feature tests: own/administrative deactivation, current-password recheck,
  last global/site admin, authorization and site boundaries, rollback without
  partial grants, preservation, actual token/camera revocation, existing
  profile behavior, Web approval followed by ordinary API token/me access.
- `scripts/verify-account-lifecycle.ps1 -PhpPath <php>`: temporary
  MariaDB 10.6.23, RAM-only data, random loopback port and random ownership
  marker checked before any migration/mutation/cleanup. Uses existing auth
  migrations, not Core or a development DB. Two worker tests observe an actual
  InnoDB lock wait, then assert the losing deactivation is rejected. A third
  verifies native membership upsert/status and creation-history retention.
- The Web backend CI runs that explicit integration test after its normal
  SQLite suite. The default Feature/Unit suite does not silently count these
  MariaDB tests as executed.

## Still pending, in order

1. Additive personal fields/account version; preserve existing full names
   without guessing their components. Share validation with Blade.
2. Own profile/password API on existing Sanctum session, narrow own-write
   scope, strong preconditions and server-side actor identity.
3. Site-scoped administrative API, explicit account provisioning, idempotent
   creation on the authentication DB without persisting password digests as
   request fingerprints, and other-account password reset.
4. Optional Desktop consumers/UI, then Main migration and accepted offline
   DEC-088 requirements. No implicit Core fallback or second daily login.

No new endpoints/scopes, schema migration, dependency-lock changes, real DB
mutation, server deployment, SMTP delivery or physical hardware are part of
this lifecycle unit. The Mobile 26-operation manifest and `/me` DTO are unchanged.
