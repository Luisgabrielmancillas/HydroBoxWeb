<?php

declare(strict_types=1);

use App\Models\EdgePrincipal;
use App\Repositories\Core\ControlRepository;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ControlAuthorityTestDatabase;

require dirname(__DIR__).'/vendor/autoload.php';

$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->loadEnvironmentFrom('.env.testing.example');
$app->make(ConsoleKernel::class)->bootstrap();

config()->set('hydrobox.core_connection', 'sqlite');
config()->set('hydrobox.core_site_key', 'university-lab');
config()->set('hydrobox.core_device_key', 'edge_main');
CarbonImmutable::setTestNow('2026-09-09T09:00:00Z');

Schema::create('api_edge_principals', function (Blueprint $table): void {
    $table->id();
    $table->uuid('principal_uuid')->unique();
    $table->string('site_key', 50);
    $table->string('device_key', 50);
    $table->string('name', 100);
    $table->boolean('is_active')->default(false);
    $table->timestamps();
    $table->unique(['site_key', 'device_key']);
});
Schema::create('personal_access_tokens', function (Blueprint $table): void {
    $table->id();
    $table->morphs('tokenable');
    $table->text('name');
    $table->string('token', 64)->unique();
    $table->text('abilities')->nullable();
    $table->timestamp('last_used_at')->nullable();
    $table->timestamp('expires_at')->nullable();
    $table->timestamps();
});
ControlAuthorityTestDatabase::install();
Schema::table('actuators', fn (Blueprint $table) => $table->boolean('is_active')->default(true));
config()->set('hydrobox_mqtt_v1.enabled', false);

$principal = EdgePrincipal::create([
    'principal_uuid' => 'aaaaaaaa-1111-4111-8111-aaaaaaaaaaaa',
    'site_key' => 'university-lab',
    'device_key' => 'edge_main',
    'name' => 'Cross-repo Sync v1 test Edge',
    'is_active' => true,
]);
$plainToken = 'hydrobox-sync-v1-test-token';
DB::table('personal_access_tokens')->insert([
    'tokenable_type' => EdgePrincipal::class,
    'tokenable_id' => $principal->getKey(),
    'name' => 'cross-repo-sync-v1',
    'token' => hash('sha256', $plainToken),
    'abilities' => json_encode(['sync:read', 'sync:write'], JSON_THROW_ON_ERROR),
    'created_at' => CarbonImmutable::now(),
    'updated_at' => CarbonImmutable::now(),
]);

$http = $app->make(HttpKernel::class);

while (($line = fgets(STDIN)) !== false) {
    try {
        $message = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($message)) {
            throw new RuntimeException('Bridge message must be an object.');
        }
        $operation = $message['operation'] ?? 'request';
        if ($operation === 'snapshot') {
            bridgeWrite(['ok' => true, 'snapshot' => bridgeSnapshot()]);

            continue;
        }
        if ($operation === 'shutdown') {
            bridgeWrite(['ok' => true]);
            break;
        }
        if ($operation === 'create_authority_command') {
            // Trusted test fixture only, never an HTTP route or human grant.
            bridgeWrite(['ok' => true, 'command' => app(ControlRepository::class)->createAuthorityCommand($message['command'])]);

            continue;
        }
        if ($operation !== 'request') {
            throw new RuntimeException('Unsupported bridge operation.');
        }

        $headers = is_array($message['headers'] ?? null) ? $message['headers'] : [];
        $server = [
            'HTTPS' => 'on',
            'HTTP_HOST' => 'hydrobox.test',
            'SERVER_NAME' => 'hydrobox.test',
            'SERVER_PORT' => '443',
        ];
        foreach ($headers as $name => $value) {
            if (! is_string($name) || ! is_string($value)) {
                throw new RuntimeException('Bridge headers must be strings.');
            }
            $key = strtoupper(str_replace('-', '_', $name));
            $server[in_array($key, ['CONTENT_TYPE', 'CONTENT_LENGTH'], true) ? $key : 'HTTP_'.$key] = $value;
        }
        $body = base64_decode((string) ($message['body_base64'] ?? ''), true);
        if ($body === false) {
            throw new RuntimeException('Bridge request body is not valid base64.');
        }
        $request = Request::create(
            (string) ($message['path'] ?? '/'),
            (string) ($message['method'] ?? 'GET'),
            [],
            [],
            [],
            $server,
            $body,
        );
        $response = $http->handle($request);
        $responseHeaders = [];
        foreach ($response->headers->all() as $name => $values) {
            $responseHeaders[$name] = implode(', ', $values);
        }
        bridgeWrite([
            'ok' => true,
            'status' => $response->getStatusCode(),
            'headers' => $responseHeaders,
            'body_base64' => base64_encode((string) $response->getContent()),
        ]);
        $http->terminate($request, $response);
    } catch (Throwable $error) {
        bridgeWrite([
            'ok' => false,
            'error_type' => $error::class,
            'error' => $error->getMessage(),
        ]);
    }
}

CarbonImmutable::setTestNow();

function bridgeSnapshot(): array
{
    return [
        'sync_batches' => DB::table('sync_ingest_batches')->count(),
        'sync_events' => DB::table('sync_ingest_events')->count(),
        'sync_receipts' => DB::table('sync_event_receipts')->count(),
        'local_registrations' => DB::table('local_command_registrations')->count(),
        'authority_changes' => DB::table('control_authority_changes')->count(),
        'fan_authority' => DB::table('control_authority_heads')->where('actuator_id', 3)->value('change_uuid'),
        'command_count' => DB::table('actuator_commands')->count(),
        'command_states' => DB::table('actuator_commands')->pluck('status_key', 'command_uuid')->all(),
        'command_errors' => DB::table('actuator_commands')->pluck('error_message', 'command_uuid')->all(),
        'command_acknowledged_at' => DB::table('actuator_commands')->pluck('acknowledged_at', 'command_uuid')->all(),
        'mqtt_outbox_count' => DB::table('sync_outbox')->count(),
        'fan_desired_state' => DB::table('actuator_states')->where('actuator_id', 3)->value('desired_state'),
        'command_status' => DB::table('actuator_commands')
            ->where('command_uuid', '33333333-3333-4333-8333-333333333333')
            ->value('status_key'),
        'dosing_status' => DB::table('dosing_requests')
            ->where('request_uuid', '44444444-4444-4444-8444-444444444444')
            ->value('status_key'),
    ];
}

function bridgeWrite(array $value): void
{
    fwrite(STDOUT, json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES).PHP_EOL);
    fflush(STDOUT);
}
