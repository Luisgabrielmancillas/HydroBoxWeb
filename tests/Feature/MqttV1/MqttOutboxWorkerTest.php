<?php

use App\Contracts\MqttV1Publisher;
use App\Repositories\Core\MqttOutboxRepository;
use App\Services\MqttV1\MqttOutboxWorker;
use App\Support\MqttV1\MqttPublication;
use App\Support\MqttV1\MqttPublishException;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

final class RecordingMqttV1Publisher implements MqttV1Publisher
{
    public array $publications = [];

    public function __construct(public int $failuresRemaining = 0) {}

    public function publish(MqttPublication $publication): void
    {
        $this->publications[] = $publication;
        if ($this->failuresRemaining > 0) {
            $this->failuresRemaining--;
            throw new MqttPublishException('mqtt.broker_unavailable');
        }
    }
}

function mqttWorkerCommandFixture(): array
{
    $fixtures = json_decode(
        file_get_contents(__DIR__.'/../../../docs/mqtt/v1/golden_messages.json'),
        true,
        512,
        JSON_THROW_ON_ERROR,
    );

    return $fixtures['valid'][0];
}

function insertMqttWorkerCommand(array $case, array $outbox = []): string
{
    $payload = json_encode($case['payload'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    $uuid = $case['payload']['message_id'];
    DB::table('actuator_commands')->insert([
        'command_uuid' => $uuid,
        'status_key' => 'pending',
        'sent_at' => null,
        'failed_at' => null,
        'error_message' => null,
    ]);
    DB::table('sync_outbox')->insert([
        'event_uuid' => $uuid,
        'event_type' => $outbox['event_type'] ?? 'mqtt.command.requested',
        'aggregate_type' => 'actuator_command',
        'aggregate_key' => $outbox['aggregate_key'] ?? $uuid,
        'source_key' => 'web',
        'payload_version' => 1,
        'payload' => $payload,
        'occurred_at' => '2026-09-08 12:00:00.000000',
        'status_key' => $outbox['status_key'] ?? 'pending',
        'attempt_count' => $outbox['attempt_count'] ?? 0,
        'next_attempt_at' => $outbox['next_attempt_at'] ?? '2026-09-08 12:00:00.000000',
        'last_attempt_at' => null,
        'synced_at' => null,
        'last_error' => null,
        'created_at' => '2026-09-08 12:00:00.000000',
    ]);

    return $payload;
}

beforeEach(function () {
    config()->set('hydrobox.core_connection', 'sqlite');
    config()->set('hydrobox_mqtt_v1.enabled', true);
    config()->set('hydrobox_mqtt_v1.batch_size', 100);
    config()->set('hydrobox_mqtt_v1.claim_lease_seconds', 30);
    config()->set('hydrobox_mqtt_v1.retry_initial_ms', 250);
    config()->set('hydrobox_mqtt_v1.retry_max_ms', 30000);

    Schema::create('actuator_commands', function (Blueprint $table) {
        $table->string('origin_key')->default('central');
        $table->increments('actuator_command_id');
        $table->uuid('command_uuid')->unique();
        $table->string('status_key');
        $table->dateTime('sent_at')->nullable();
        $table->dateTime('failed_at')->nullable();
        $table->string('error_message')->nullable();
    });
    Schema::create('dosing_requests', function (Blueprint $table) {
        $table->increments('dosing_request_id');
        $table->uuid('request_uuid')->unique();
        $table->string('status_key');
        $table->dateTime('failed_at')->nullable();
        $table->string('error_message')->nullable();
    });
    Schema::create('sync_outbox', function (Blueprint $table) {
        $table->increments('sync_outbox_id');
        $table->uuid('event_uuid')->unique();
        $table->string('event_type');
        $table->string('aggregate_type');
        $table->string('aggregate_key');
        $table->string('source_key');
        $table->unsignedSmallInteger('payload_version');
        $table->text('payload');
        $table->dateTime('occurred_at');
        $table->string('status_key');
        $table->unsignedInteger('attempt_count');
        $table->dateTime('next_attempt_at');
        $table->dateTime('last_attempt_at')->nullable();
        $table->dateTime('synced_at')->nullable();
        $table->string('last_error', 1000)->nullable();
        $table->dateTime('created_at');
        $table->dateTime('updated_at')->nullable();
    });
});

it('publishes exact outbox bytes once and maps transport acceptance only to sent', function () {
    $payload = insertMqttWorkerCommand(mqttWorkerCommandFixture());
    $publisher = new RecordingMqttV1Publisher;
    $worker = new MqttOutboxWorker(new MqttOutboxRepository, $publisher, fn (): int => 0);

    $summary = $worker->run(CarbonImmutable::parse('2026-09-08T12:03:00Z'));
    $second = $worker->run(CarbonImmutable::parse('2026-09-08T12:03:01Z'));

    expect($summary)->toMatchArray(['claimed' => 1, 'accepted' => 1, 'retried' => 0])
        ->and($second['claimed'])->toBe(0)
        ->and($publisher->publications)->toHaveCount(1)
        ->and($publisher->publications[0]->payload)->toBe($payload)
        ->and($publisher->publications[0]->qos)->toBe(1)
        ->and($publisher->publications[0]->retained)->toBeFalse()
        ->and(DB::table('sync_outbox')->value('status_key'))->toBe('synced')
        ->and(DB::table('actuator_commands')->value('status_key'))->toBe('sent')
        ->and(DB::table('actuator_commands')->value('sent_at'))->not->toBeNull();
});

it('logs MQTT lifecycle metadata without the immutable payload', function () {
    Log::spy();
    $case = mqttWorkerCommandFixture();
    insertMqttWorkerCommand($case);
    $uuid = $case['payload']['message_id'];
    $publisher = new RecordingMqttV1Publisher;

    (new MqttOutboxWorker(new MqttOutboxRepository, $publisher, fn (): int => 0))
        ->run(CarbonImmutable::parse('2026-09-08T12:03:00Z'));

    Log::shouldHaveReceived('info')->with(
        'mqtt.v1.publish.accepted',
        [
            'component' => 'mqtt_v1_outbox',
            'event_uuid' => $uuid,
            'message_id' => $uuid,
            'correlation_id' => $uuid,
            'operation' => 'mqtt.command.requested',
            'outcome' => 'accepted',
            'attempts' => 1,
            'site_key' => $case['payload']['site_key'],
            'device_key' => $case['payload']['device_key'],
        ],
    )->once();
});

it('retries broker failure with the same bytes uuid and bounded delay', function () {
    $payload = insertMqttWorkerCommand(mqttWorkerCommandFixture());
    $publisher = new RecordingMqttV1Publisher(1);
    $worker = new MqttOutboxWorker(new MqttOutboxRepository, $publisher, fn (): int => 0);
    $clock = CarbonImmutable::parse('2026-09-08T12:03:00Z');

    $first = $worker->run($clock);
    $early = $worker->run($clock->addMilliseconds(249));
    $second = $worker->run($clock->addMilliseconds(250));

    expect($first)->toMatchArray(['claimed' => 1, 'retried' => 1])
        ->and($early['claimed'])->toBe(0)
        ->and($second)->toMatchArray(['claimed' => 1, 'accepted' => 1])
        ->and($publisher->publications)->toHaveCount(2)
        ->and($publisher->publications[0]->messageId)->toBe($publisher->publications[1]->messageId)
        ->and($publisher->publications[0]->payload)->toBe($payload)
        ->and($publisher->publications[1]->payload)->toBe($payload)
        ->and((int) DB::table('sync_outbox')->value('attempt_count'))->toBe(2);
});

it('recovers an abandoned claim after its lease without changing identity', function () {
    insertMqttWorkerCommand(mqttWorkerCommandFixture(), [
        'status_key' => 'processing',
        'attempt_count' => 1,
        'next_attempt_at' => '2026-09-08 12:02:59.000000',
    ]);
    $publisher = new RecordingMqttV1Publisher;
    $worker = new MqttOutboxWorker(new MqttOutboxRepository, $publisher, fn (): int => 0);

    $summary = $worker->run(CarbonImmutable::parse('2026-09-08T12:03:00Z'));

    expect($summary)->toMatchArray(['claimed' => 1, 'accepted' => 1])
        ->and($publisher->publications[0]->attempt)->toBe(2)
        ->and((int) DB::table('sync_outbox')->value('attempt_count'))->toBe(2);
});

it('expires an intent terminally without publishing or fabricating acknowledgement', function () {
    $case = mqttWorkerCommandFixture();
    $case['payload']['expires_at'] = '2026-09-08T12:02:00.000000Z';
    insertMqttWorkerCommand($case);
    $publisher = new RecordingMqttV1Publisher;
    $worker = new MqttOutboxWorker(new MqttOutboxRepository, $publisher, fn (): int => 0);

    $summary = $worker->run(CarbonImmutable::parse('2026-09-08T12:03:00Z'));

    expect($summary)->toMatchArray(['claimed' => 1, 'expired' => 1, 'accepted' => 0])
        ->and($publisher->publications)->toHaveCount(0)
        ->and(DB::table('sync_outbox')->value('status_key'))->toBe('error')
        ->and(DB::table('sync_outbox')->value('last_error'))->toBe('mqtt.message_expired')
        ->and(DB::table('actuator_commands')->value('status_key'))->toBe('expired')
        ->and(DB::table('actuator_commands')->value('sent_at'))->toBeNull();

    expect($worker->run(CarbonImmutable::parse('2099-01-01T00:00:00Z'))['claimed'])->toBe(0);
});

it('rejects an event type and schema conflict terminally', function () {
    insertMqttWorkerCommand(mqttWorkerCommandFixture(), ['event_type' => 'mqtt.dosing.requested']);
    $publisher = new RecordingMqttV1Publisher;
    $worker = new MqttOutboxWorker(new MqttOutboxRepository, $publisher, fn (): int => 0);

    $summary = $worker->run(CarbonImmutable::parse('2026-09-08T12:03:00Z'));

    expect($summary)->toMatchArray(['claimed' => 1, 'rejected' => 1, 'accepted' => 0])
        ->and($publisher->publications)->toHaveCount(0)
        ->and(DB::table('sync_outbox')->value('last_error'))->toBe('mqtt.payload_conflict')
        ->and(DB::table('actuator_commands')->value('status_key'))->toBe('pending');
});

it('rejects outbox metadata that conflicts with the immutable envelope', function () {
    insertMqttWorkerCommand(mqttWorkerCommandFixture(), [
        'aggregate_key' => '44444444-4444-4444-8444-444444444444',
    ]);
    $publisher = new RecordingMqttV1Publisher;
    $worker = new MqttOutboxWorker(new MqttOutboxRepository, $publisher, fn (): int => 0);

    $summary = $worker->run(CarbonImmutable::parse('2026-09-08T12:03:00Z'));

    expect($summary)->toMatchArray(['claimed' => 1, 'rejected' => 1, 'accepted' => 0])
        ->and($publisher->publications)->toHaveCount(0)
        ->and(DB::table('sync_outbox')->value('last_error'))->toBe('mqtt.payload_conflict')
        ->and(DB::table('actuator_commands')->value('status_key'))->toBe('pending');
});

it('rejects an accidental local outbox without publishing or changing local evidence', function (string $status) {
    insertMqttWorkerCommand(mqttWorkerCommandFixture());
    DB::table('actuator_commands')->update(['origin_key' => 'edge_local', 'status_key' => $status]);
    $before = DB::table('actuator_commands')->first();
    $publisher = new RecordingMqttV1Publisher;
    $worker = new MqttOutboxWorker(new MqttOutboxRepository, $publisher);
    $summary = $worker->run(CarbonImmutable::parse('2026-09-08T12:03:00Z'));
    expect($summary)->toMatchArray(['claimed' => 1, 'rejected' => 1, 'accepted' => 0])
        ->and($publisher->publications)->toHaveCount(0)
        ->and(DB::table('actuator_commands')->first())->toEqual($before)
        ->and(DB::table('sync_outbox')->value('last_error'))->toBe('mqtt.local_command_not_dispatchable')
        ->and($worker->run(CarbonImmutable::parse('2099-01-01T00:00:00Z'))['claimed'])->toBe(0);
})->with(['pending', 'sent']);

it('remains inert by default when MQTT v1 is disabled', function () {
    insertMqttWorkerCommand(mqttWorkerCommandFixture());
    config()->set('hydrobox_mqtt_v1.enabled', false);
    $publisher = new RecordingMqttV1Publisher;
    $worker = new MqttOutboxWorker(new MqttOutboxRepository, $publisher);

    $summary = $worker->run(CarbonImmutable::parse('2026-09-08T12:03:00Z'));

    expect($summary['disabled'])->toBeTrue()
        ->and($summary['claimed'])->toBe(0)
        ->and($publisher->publications)->toHaveCount(0)
        ->and(DB::table('sync_outbox')->value('status_key'))->toBe('pending');
});
