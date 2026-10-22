# Human accounts — shared lifecycle and own profile

2026-10-21. Shared policy accepted in Desktop DEC-089. Lifecycle abf4922 is
published. The additive own-profile unit df73bfc is published and its own CI
39722815597 passed both jobs on the first attempt (350 Laravel/3313 assertions,
6 MariaDB/50 assertions, 20 frontend contracts, audits and build). The first
administrative list/read/create unit fc619d7 is now published by explicit
authorization (own CI39726180266 SUCCESS both jobs, first attempt: 374 Laravel/
3538 assertions, 8 MariaDB/69, 20 frontend contracts, audits and build). The subsequent versioned
edit/status/deactivation/password-reset unit is prepared locally. Desktop
consumers and Main migration remain pending. The
existing Laravel backend/authentication remains authoritative.

## Site account administration (published list/create; local mutation unit)

- `GET /api/v1/sites/{site_key}/users` and `GET .../users/{user_uuid}` require
  administrator plus `user:read`; `POST .../users` requires `user:write`.
  Only administrator token issue/rotation emits those scopes. Existing access
  tokens gain no scopes. User state, persisted token and site membership are
  rechecked in the service; writes take the same ordered administrator fence as
  lifecycle changes. No new authentication system or direct client DB access.
- List/show exclude the actor, unsupported roles/states, and any account with
  a foreign membership (even inactive). Local inactive memberships remain
  visible for management. Unprovisioned requested accounts remain visible for
  later explicit approval; unrelated unprovisioned active accounts do not.
  This is the current single-Core/site boundary, not general multitenancy.
- List supports limit 1..100 (default50), q (name/email LIKE search, max100),
  role_key and status_key. Keyset UUID ordering and existing signed CursorCodec
  are reused. Cursors are scoped to actor/site/filters. Pages are bounded, not
  a frozen global snapshot. DTO is explicit personal fields/role/status/version,
  never numeric IDs or credential hashes. Responses are no-store; show has ETag.
- Create accepts legacy full name OR explicit first name/surnames, contact,
  administrator/operator role and confirmed password using shared ProfileInput.
  It creates an active identity and explicit membership in ONE authentication
  transaction. It never adopts an existing email, changes an existing account,
  backfills grants or guesses Core identity. No notification/SMTP is implied.
- Mandatory UUID Idempotency-Key identifies one creation for actor+site. The
  small `api_account_creations` table holds only actor ID, site, operation UUID,
  created user UUID and timestamp (plus row ID). No payload, cached response,
  password/plain hash/fingerprint, second password hash or expiration task.
  The password hash exists only in users via the existing Laravel hasher.
- ANY repeat of a completed key returns 409 `account.creation_already_completed`
  and Location for the currently visible account. It does not validate/apply
  a replacement password or silently replay a success. GET Location can
  reconcile identity/contact/state, not prove the current credential. If the
  target is no longer visible, return404 without Location. No automatic WRITE
  retry. This is intentionally different from the Core payload-fingerprint
  journal; it avoids persisting a fast digest of a password-bearing request.
- Serialization plus a unique actor/site/operation constraint prevent two
  admitted repeats from creating duplicates. Grant/receipt failure rolls back
  synthetic tests; SQL diagnostics contain only exception type, not bindings.
  A real lost commit response remains uncertain: no fictitious rollback claim.
  Receipt rows have no automatic TTL and remain metadata per successful create;
  normal logical deactivation retains identities/receipts. No cleanup service.
- bcrypt null bytes are rejected by shared validation (like >72 bytes), rather
  than reaching a hasher ValueError; own profile/register/reset share that rule.

### Versioned edits, status, logical deactivation and reset (subsequent unit)

- `PATCH/DELETE .../users/{user_uuid}` and `PUT .../users/{user_uuid}/password`
  use the same `user:write` scope, administrator/site checks, configured-site
  binding and explicit other-account visibility. The actor's own UUID returns
  404, including reset: own password still requires the current password via
  the existing profile flow. Operators cannot use administrative routes even
  with an overbroad token. No changes to existing role assignments.
- Every write requires the strong account ETag from GET. Missing/malformed is
  422; another identity/stale version is412 after actor/target checks under
  locks, before validating editable values. No automatic replay or merge.
  The existing ordered administrator fence is reused, then current actor/token/
  membership and target are rechecked. A revoked in-flight administrator cannot
  complete a queued write or leave the site without an active administrator.
- PATCH permits only personal fields and optional active/inactive status;
  omitted fields are retained. ProfileInput::changes shares validation/name
  composition with own API/Blade profile, not a second profile implementation.
  AccountLifecycleService performs the combined personal/status save in the
  same authentication transaction, reusing last-admin and explicit-grant rules.
  Approval grants the site atomically; editing a pending profile alone does not.
  Access-only reactivation also increments account_version, preserving previous
  membership creation time. Status requested cannot be newly assigned.
- DELETE means logical deactivation, never user/history deletion. It revokes
  target API families/camera grants through the existing observer. Stale repeat
  gives412; a deliberate request with the current inactive ETag is a no-op204.
  DELETE accepts no body/query fields. Inactive identity remains readable by
  its authorized site administrator.
- Reset accepts confirmed new password only, hashes using Laravel, rotates
  remember_token and revokes every target API family/camera grant inside the
  same transaction. It changes neither role/status nor site grants and does not
  end the administrator's session. It cannot substitute for own current-password
  verification. No credentials/fast password fingerprints in receipts/logs and
  no automatic retry. A lost response remains uncertain; GET cannot prove the
  password, and immediate logout of every Blade cookie is not claimed.
- SQL failures return a generic503 with type-only diagnostics, not query/hash
  bindings. Synthetic approval/reset failure tests prove rollback of profile,
  status, grant and version. No new schema or general write journal in this unit.

Main and Desktop consumers remain unchanged. No real migration, server, SMTP,
hardware or offline activation is implied by these backend-only units.

### Versioned mutation unit verification (local, not yet published)

Canonical verify-web PASS: 402 Laravel tests /3764 assertions (29.56s), 20
frontend contracts, Vite build, audit0, unchanged dependency locks. Pint PASS;
syntax covers 326 tracked PHP files plus the new mutation test separately.
Focused API/profile/OpenAPI tests pass100 /1754 assertions (4.28s), not added
again to the full-suite count. Temporary MariaDB10.6.23 passes10 tests /90
assertions in Windows9.15s and Linux PHP8.3 120.81s. New races observe a real
worker-specific InnoDB wait: stale password reset loses with412; a suspended
administrator cannot deactivate the remaining administrator (401). Existing
creation/profile/last-admin races remain covered. Containers owned by these
tests have been removed. Synthetic fixtures only, no real account/migration,
server, SMTP or hardware. Desktop compatibility96 identity/login/camera tests
PASS (0.995s), runtime unchanged. No schema, dependency-lock or Mobile manifest change.
An initial membership-history assertion reused a query builder whose selected
column had changed; the fixture now reads a fresh row. No runtime guard was
relaxed to pass that assertion.

### Previous list/read/create verification (fc619d7)

Local verification of this unit: canonical verify-web PASS, 374 Laravel tests
/3538 assertions (25.49s), 20 frontend contracts, Vite and audit0. Pint PASS;
syntax for 322 tracked PHP plus the four new files checked separately. MariaDB
10.6.23 temporary tests pass 8/69 assertions in Windows (7.00s) and PHP8.3
Linux (77.50s), including the two new real-lock races. Desktop identity/login/
camera compatibility passes96 tests (1.242s); no Desktop runtime changes.
The initial cross-actor cursor test exposed a cached guard in the test fixture,
not a runtime bypass; switching synthetic identities now clears that guard.
Upgrade leaves pre-existing users/grants intact; receipt-failure fixture proves
atomic rollback. Locks and Mobile manifest unchanged. No pending owned test
containers or external credentials; published fc619d7 now has its own remote
CI39726180266 SUCCESS backend/frontend first attempt (374 Laravel5.73s,
8 MariaDB1.17s), not a green claim for the subsequent local unit.

## Own profile/password API (published df73bfc)

- New nullable `first_name`, `paternal_last_name`, `maternal_last_name`, `phone`
  and integer `account_version=1` on authentication `users`. Migration preserves
  all previous data/full names and never copies Core profiles or grants sites.
  Upgrade/fresh tests use SQLite memory and isolated MariaDB, not real DBs.
- `GET/PATCH /api/v1/sites/{site_key}/profile` and `PUT .../profile/password`
  use existing Sanctum, role/site authorization, rate limits and Problem Details.
  `profile:write` is own-only for both human roles; it does not open command or
  administrative writes. Old access tokens gain no scopes; issue/rotation uses
  the new scope. `/me` and the Mobile 26-operation manifest remain unchanged.
- GET/PATCH return only the documented personal DTO, a no-store response and
  strong `ETag: "<user_uuid>:<version>"`. If-Match is mandatory on both writes:
  missing/malformed gives 422; old version or another identity gives 412. Actor
  is always authenticated, never selected by body UUID, numeric ID or email.
- Partial updates retain omitted data; nullable surnames/phone can be cleared.
  Existing full `name` remains editable while components are unknown. Explicit
  first-name/surname edits compose the compatible display name; mixed legacy
  name plus components, or surname-only edits without a known first name, are
  rejected. No guessed split and no discarded known surnames. Phone is optional,
  at most 20 formatted characters with a digit. Names reject control characters;
  first name/surnames are bounded to 80, legacy full name to 255. Email is
  canonicalized and uniqueness checked under lock plus the DB unique index;
  changing it clears verification, an equivalent spelling does not.
- Blade profile/password forms reuse the service/validation and carry UUID+
  version preconditions. Structured accounts edit components; legacy accounts
  retain their full name form. A conflict redirects to fresh server values
  without replaying a write or reflashing stale form input. Password success
  logs out the submitting browser and requires normal login; other browsers'
  immediate cookie invalidation is not claimed.
- The observer increments account_version atomically for tracked profile,
  password, role and state changes, including broker/lifecycle/model writes.
  This prevents version regression from stale model instances; direct SQL is
  still not a supported account-management API.
- Password requires current + new + confirmation. The current hash is checked
  again under the owning account lock. Existing Laravel hash/broker are reused;
  bcrypt rejects new passwords over 72 **bytes**, without Unicode truncation.
  Registration and broker reset use the same new-password rule. Password SQL
  failures roll back and produce type-only diagnostics/503, not query bindings
  containing hashes. No automatic retries, credential snapshots or saved secret.
- Token issue rechecks the verified credential snapshot under lock. Rotation,
  revocation and password mutation take user -> refresh locks consistently;
  a refresh waiting for password revocation cannot create a new valid family.
  In-flight profile writes recheck token existence under lock. Camera creation
  also rejects a persisted API token revoked while its request was waiting;
  existing cookie authorization is not replaced by another login.

Final local evidence: 350 Laravel tests /3313 assertions (23.06s), all 20
frontend contract tests, Vite build, lock audit zero vulnerabilities and Pint
PASS. Existing syntax check covers 315 tracked PHP files; all seven new PHP
files were checked separately. Fresh/upgrade evidence includes 6 MariaDB tests
/50 assertions in Windows (5.05s) and Linux PHP 8.3 (53.00s): last-admin
global/site waits, membership upsert, legacy-data upgrade, stale profile writer
412 and refresh waiting on password revocation 401. A failed password-storage
test confirms rollback without credential-binding exposure. Desktop's existing
API identity/camera/login suites pass 96 tests (1.106s), no runtime changes.
Owned temporary containers were removed; the reusable local PHP test image
and scratch helper are outside Git. No real migration, SMTP or hardware test.

## CI failure diagnosis for published abf4922

Run 39713772186: Laravel 312 tests passed; backend failed because the new
integration detector did not observe either wait, and frontend audit failed on
the retired npm quick endpoint (400). Build/media/style were not executed in
that frontend job; no remote green is claimed.

Reproduced with PHP 8.3 Linux, MariaDB 10.6.23 and synthetic accounts: the worker
was really in a primary-record LOCK WAIT, shown for its connection ID by
SHOW ENGINE INNODB STATUS, while INNODB_TRX/LOCK_WAITS did not show that worker.
The detector now asserts that exact waiting thread's engine status before
releasing the winning transaction, not merely a delay. The raw engine status
is never printed because it can contain credential row contents. No runtime
locking rule was removed. Fixture cleanup explicitly deletes synthetic Sanctum
polymorphic tokens, which do not have a user FK.

Node 22/npm 10.9.9 reproduced quick-audit failure (503); the same canonical lock
audited with npm 11.17.0 on Node 22 returned zero vulnerabilities. CI now pins
that compatible npm client and audits the canonical lock explicitly. Project
dependency locks are unchanged, audit remains mandatory, and runtime/framework
dependencies are not upgraded. Verification subsequently passed on df73bfc in
run39722815597 (both jobs, first attempt); no need to rerun the failed old SHA.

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

## Previous lifecycle verification (abf4922)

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

1. Obtain authorization before publishing the new administrative mutation unit.
   Published fc619d7 and profile/CI fixes are green remotely. No real migration or deployment
   has been run; do not activate Main on this checkpoint.
2. Optional Desktop account/profile consumers/UI on the shared API session.
   Recovery must explicitly link to the existing Web broker flow, not another
   account authority or local reset of a central account.
3. Main migration and accepted offline
   DEC-088 requirements. No implicit Core fallback or second daily login.

No dependency-lock changes, real DB mutation, server deployment, SMTP delivery
or physical hardware are part of these local units. The Mobile 26-operation
manifest and `/me` DTO are unchanged. Appearance remains local QSettings.
