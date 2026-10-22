<?php

use App\Exceptions\ApiV1Exception;
use App\Models\User;
use App\Services\Auth\AdminAccountService;
use App\Services\Auth\HumanTokenService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

function administrativeIdentity($case, string $role = 'admin'): array
{
    $actor = User::factory()->create(['role' => $role]);
    DB::table('api_site_memberships')->insert(['user_id' => $actor->id, 'site_key' => 'university-lab', 'is_active' => true]);
    $pair = app(HumanTokenService::class)->issue($actor, 'synthetic-administration');
    app('auth')->forgetGuards();
    $case->withToken($pair['access_token']);

    return [$actor, $pair];
}

function accountCreationInput(array $changes = []): array
{
    return array_replace(['first_name' => 'Ana María', 'paternal_last_name' => 'Del Río', 'maternal_last_name' => 'López',
        'phone' => '+52 55 1234 5678', 'email' => 'new-account@example.test', 'role_key' => 'operator',
        'password' => 'synthetic-new-password', 'password_confirmation' => 'synthetic-new-password'], $changes);
}

test('administrative creation stores an explicit atomic grant without copying Core identity', function (string $role) {
    administrativeIdentity($this);
    $key = (string) Str::uuid();
    $response = $this->withHeader('Idempotency-Key', $key)->postJson('/api/v1/sites/university-lab/users', accountCreationInput(['role_key' => $role]))
        ->assertCreated()->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('data.name', 'Ana María Del Río López')->assertJsonPath('data.role_key', $role)
        ->assertJsonPath('data.status_key', 'active')->assertJsonPath('data.version', 1)
        ->assertDontSee('synthetic-new-password');
    $uuid = $response->json('data.user_uuid');
    $response->assertHeader('Location', '/api/v1/sites/university-lab/users/'.$uuid)->assertHeader('ETag', '"'.$uuid.':1"');
    $user = User::where('api_uuid', $uuid)->firstOrFail();
    expect(Hash::check('synthetic-new-password', $user->password))->toBeTrue()->and($user->email_verified_at)->toBeNull();
    expect(DB::table('api_site_memberships')->where('user_id', $user->id)->where('site_key', 'university-lab')->where('is_active', true)->count())->toBe(1);
    expect(Schema::getColumnListing('api_account_creations'))->toBe(['id', 'actor_id', 'site_key', 'operation_uuid', 'user_uuid', 'created_at']);
    expect(DB::table('api_account_creations')->value('operation_uuid'))->toBe($key);
    expect(array_keys($response->json('data')))->not->toContain('id', 'password', 'remember_token', 'access_token');
})->with(['operator', 'administrator']);

test('a completed operation key reports its account without accepting a replacement password or new payload', function () {
    administrativeIdentity($this);
    $key = (string) Str::uuid();
    $path = '/api/v1/sites/university-lab/users';
    $uuid = $this->withHeader('Idempotency-Key', $key)->postJson($path, accountCreationInput())->assertCreated()->json('data.user_uuid');
    $user = User::where('api_uuid', $uuid)->firstOrFail();
    $hash = $user->password;
    $user->update(['password' => 'changed-after-creation']);
    $this->postJson($path, accountCreationInput(['email' => 'different@example.test', 'password' => 'replacement', 'password_confirmation' => 'replacement']))
        ->assertConflict()->assertJsonPath('code', 'account.creation_already_completed')
        ->assertHeader('Location', $path.'/'.$uuid)->assertDontSee('replacement')->assertDontSee($hash);
    $this->getJson($path.'/'.$uuid)->assertOk()->assertJsonPath('data.email', 'new-account@example.test');
    expect(User::count())->toBe(2)->and(DB::table('api_account_creations')->count())->toBe(1)
        ->and(Hash::check('changed-after-creation', $user->refresh()->password))->toBeTrue();
});

test('creation validates shared personal fields privilege boundaries and secrets before any insert', function (array $changes) {
    administrativeIdentity($this);
    $this->withHeader('Idempotency-Key', (string) Str::uuid())->postJson('/api/v1/sites/university-lab/users', accountCreationInput($changes))
        ->assertUnprocessable()->assertJsonPath('code', 'request.validation_failed')->assertDontSee('synthetic-new-password');
    expect(User::count())->toBe(1)->and(DB::table('api_account_creations')->count())->toBe(0)
        ->and(DB::table('api_site_memberships')->count())->toBe(1);
})->with([
    [['email' => 'not-an-email']], [['phone' => 'letters']], [['role_key' => 'service']],
    [['name' => 'Mixed name']], [['first_name' => null]], [['first_name' => str_repeat('a', 81)]],
    [['password_confirmation' => 'different']], [['password' => str_repeat('á', 37), 'password_confirmation' => str_repeat('á', 37)]],
    [['password' => "synthetic\0password", 'password_confirmation' => "synthetic\0password"]],
    [['api_uuid' => (string) Str::uuid()]], [['estado' => 'Activo']], [['account_version' => 10]],
]);

test('legacy names remain intact and creation never attaches an existing email to a new site', function () {
    administrativeIdentity($this);
    $input = accountCreationInput();
    unset($input['first_name'], $input['paternal_last_name'], $input['maternal_last_name']);
    $input['name'] = str_repeat('á', 255);
    $uuid = $this->withHeader('Idempotency-Key', (string) Str::uuid())->postJson('/api/v1/sites/university-lab/users', $input)
        ->assertCreated()->assertJsonPath('data.name', $input['name'])->assertJsonPath('data.first_name', null)->json('data.user_uuid');
    $user = User::where('api_uuid', $uuid)->firstOrFail();
    $this->withHeader('Idempotency-Key', (string) Str::uuid())->postJson('/api/v1/sites/university-lab/users', $input)->assertUnprocessable();
    expect(User::count())->toBe(2)->and(DB::table('api_site_memberships')->where('user_id', $user->id)->count())->toBe(1);
});

test('operator cannot administer even with forged broad token abilities and old admin tokens gain no scopes', function () {
    [$operator] = administrativeIdentity($this, 'usuario');
    $broad = $operator->createToken('synthetic-broad', ['*'])->plainTextToken;
    $this->withToken($broad)->getJson('/api/v1/sites/university-lab/users')->assertForbidden();
    $this->postJson('/api/v1/sites/university-lab/users', accountCreationInput())->assertForbidden();
    [$admin] = administrativeIdentity($this);
    $old = $admin->createToken('synthetic-old', ['profile:read'])->plainTextToken;
    $this->withToken($old)->getJson('/api/v1/sites/university-lab/users')->assertForbidden();
});

test('listing and reads exclude actor foreign memberships and unrelated unprovisioned active accounts', function () {
    [$actor] = administrativeIdentity($this);
    $local = User::factory()->create(['estado' => 'Inactivo']);
    $foreign = User::factory()->create();
    $multi = User::factory()->create();
    $unprovisioned = User::factory()->create();
    $pending = User::factory()->create(['estado' => 'Solicitado']);
    foreach ([[$local, 'university-lab'], [$foreign, 'other-site'], [$multi, 'other-site'], [$multi, 'university-lab']] as [$user, $site]) {
        DB::table('api_site_memberships')->insert(['user_id' => $user->id, 'site_key' => $site, 'is_active' => false]);
    }
    $response = $this->getJson('/api/v1/sites/university-lab/users')->assertOk()->assertJsonCount(2, 'data');
    expect(array_column($response->json('data'), 'user_uuid'))->toEqualCanonicalizing([$local->api_uuid, $pending->api_uuid]);
    $this->getJson('/api/v1/sites/university-lab/users/'.$local->api_uuid)->assertOk()->assertJsonPath('data.status_key', 'inactive');
    foreach ([$actor, $foreign, $multi, $unprovisioned] as $hidden) {
        $this->getJson('/api/v1/sites/university-lab/users/'.$hidden->api_uuid)->assertNotFound();
    }
    $this->getJson('/api/v1/sites/other-site/users')->assertNotFound();
    DB::table('api_site_memberships')->where('user_id', $actor->id)->update(['is_active' => false]);
    $this->postJson('/api/v1/sites/university-lab/users', accountCreationInput())->assertNotFound();
});

test('account list filters and cursor remain bounded and bound to actor site and query', function () {
    [$actor] = administrativeIdentity($this);
    foreach (range(1, 3) as $number) {
        User::factory()->create(['name' => 'Requested '.$number, 'estado' => 'Solicitado']);
    }
    $path = '/api/v1/sites/university-lab/users';
    $first = $this->getJson($path.'?limit=1&status_key=requested&q=Requested')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.has_more', true);
    $cursor = rawurlencode($first->json('meta.next_cursor'));
    $second = $this->getJson($path.'?limit=1&status_key=requested&q=Requested&cursor='.$cursor)->assertOk()->assertJsonCount(1, 'data');
    expect($first->json('data.0.user_uuid'))->not->toBe($second->json('data.0.user_uuid'));
    $this->getJson($path.'?limit=1&status_key=active&q=Requested&cursor='.$cursor)->assertUnprocessable();
    foreach (['limit=101', 'limit=0', 'role_key=service', 'status_key=deleted', 'extra=1', 'cursor=tampered'] as $query) {
        $this->getJson($path.'?'.$query)->assertUnprocessable();
    }
    administrativeIdentity($this);
    $this->getJson($path.'?limit=1&status_key=requested&q=Requested&cursor='.$cursor)->assertUnprocessable();
});

test('creation rejects revoked in-flight admin and rolls back grant and receipt failure without leaking credentials', function () {
    [$actor, $pair] = administrativeIdentity($this);
    $actor->withAccessToken(PersonalAccessToken::findToken($pair['access_token']));
    app(HumanTokenService::class)->revokeAllForUser($actor);
    expect(fn () => app(AdminAccountService::class)->create($actor, 'university-lab', (string) Str::uuid(), accountCreationInput()))->toThrow(ApiV1Exception::class);
    administrativeIdentity($this);
    DB::unprepared("CREATE TRIGGER reject_creation_receipt BEFORE INSERT ON api_account_creations BEGIN SELECT RAISE(ABORT, 'synthetic receipt fault'); END");
    $this->withHeader('Idempotency-Key', (string) Str::uuid())->postJson('/api/v1/sites/university-lab/users', accountCreationInput())
        ->assertStatus(503)->assertJsonPath('code', 'account.creation_unavailable')->assertDontSee('synthetic-new-password')->assertDontSee('synthetic receipt fault');
    expect(User::where('email', 'new-account@example.test')->exists())->toBeFalse()->and(DB::table('api_account_creations')->count())->toBe(0);
});

test('creation requires operation UUID and never backfills grants on upgrade', function () {
    administrativeIdentity($this);
    foreach (['', 'not-a-uuid'] as $key) {
        $this->withHeader('Idempotency-Key', $key)->postJson('/api/v1/sites/university-lab/users', accountCreationInput())->assertUnprocessable();
    }
    $old = User::factory()->create();
    $before = (array) DB::table('users')->where('id', $old->id)->first();
    $migration = require database_path('migrations/2026_10_22_000000_create_api_account_creations_table.php');
    $migration->down();
    $migration->up();
    expect((array) DB::table('users')->where('id', $old->id)->first())->toBe($before)
        ->and(DB::table('api_site_memberships')->where('user_id', $old->id)->count())->toBe(0);
});

test('creation operation keys are actor scoped and completed receipts do not reveal newly foreign accounts', function () {
    administrativeIdentity($this);
    $key = (string) Str::uuid();
    $path = '/api/v1/sites/university-lab/users';
    $uuid = $this->withHeader('Idempotency-Key', $key)->postJson($path, accountCreationInput())->assertCreated()->json('data.user_uuid');
    $this->postJson($path, accountCreationInput())->assertConflict()->assertJsonPath('code', 'account.creation_already_completed');
    $user = User::where('api_uuid', $uuid)->firstOrFail();
    DB::table('api_site_memberships')->insert(['user_id' => $user->id, 'site_key' => 'foreign-site', 'is_active' => false]);
    $this->postJson($path, accountCreationInput())->assertNotFound()->assertHeaderMissing('Location')->assertDontSee($uuid);
    administrativeIdentity($this);
    $this->postJson($path, accountCreationInput(['email' => 'second-actor@example.test']))->assertCreated();
    expect(DB::table('api_account_creations')->where('operation_uuid', $key)->count())->toBe(2);
});
