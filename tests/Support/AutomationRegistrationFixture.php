<?php

namespace Tests\Support;

use App\Repositories\Core\ControlAuthorityRepository;
use App\Repositories\Core\LocalCommandRegistrationRepository;
use App\Support\SyncV1\AutomationRegistration;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;

final class AutomationRegistrationFixture
{
    public static function installSqlite(): void
    {
        ControlAuthorityTestDatabase::install();
        Schema::create('automation_rules', function (Blueprint $table) {
            $table->increments('automation_rule_id');
            $table->uuid('rule_uuid')->unique();
            $table->unsignedInteger('version');
            $table->string('name');
            $table->unsignedInteger('actuator_id');
            $table->string('action_key');
            $table->unsignedTinyInteger('target_state');
            $table->boolean('is_enabled');
            $table->dateTime('deleted_at')->nullable();
            $table->dateTime('created_at');
        });
        Schema::create('automation_executions', function (Blueprint $table) {
            $table->increments('automation_execution_id');
            $table->uuid('execution_uuid')->unique();
            $table->unsignedInteger('automation_rule_id');
            $table->dateTime('scheduled_for', 6);
            $table->unsignedInteger('actuator_id');
            $table->unsignedInteger('nutrient_id')->nullable();
            $table->string('action_key');
            $table->unsignedTinyInteger('target_state')->nullable();
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->decimal('amount_ml', 10, 3)->nullable();
            $table->string('status_key');
            $table->unsignedInteger('actuator_command_id')->nullable()->unique();
            $table->string('error_message')->nullable();
            $table->dateTime('started_at', 6)->nullable();
            $table->dateTime('finished_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->unique(['automation_rule_id', 'scheduled_for']);
            $table->foreign('automation_rule_id')->references('automation_rule_id')->on('automation_rules');
            $table->foreign('actuator_command_id')->references('actuator_command_id')->on('actuator_commands');
        });
    }

    public static function intent(): array
    {
        $value = json_decode(file_get_contents(base_path('docs/sync/local-command/v2/golden_registrations.json')), true, flags: JSON_THROW_ON_ERROR)['valid'][0]['registration'];
        $value['actor']['rule_uuid'] = (string) Str::uuid();
        $value['actor']['execution_uuid'] = Uuid::uuid5(Uuid::NAMESPACE_URL,
            'hydrobox:automation-occurrence:v1:'.$value['actor']['rule_uuid'].':'.$value['actor']['scheduled_for'])->toString();
        $value['command_uuid'] = AutomationRegistration::commandId($value['actor']['execution_uuid']);
        $value['authority_change_uuid'] = (string) Str::uuid();

        return $value;
    }

    public static function seed(ConnectionInterface $db, array $value, string $site): array
    {
        // Today's paused/deleted rule differs from the original historical action.
        $db->table('automation_rules')->insert([
            'rule_uuid' => $value['actor']['rule_uuid'], 'version' => 3,
            'name' => 'Synthetic edited calendar', 'actuator_id' => $db->table('actuators')->where('actuator_key', 'water_pump')->value('actuator_id'),
            'action_key' => 'set_state', 'target_state' => 0, 'is_enabled' => false,
            'deleted_at' => '2026-11-04 12:00:00.000000', 'created_at' => '2026-11-01 12:00:00.000000',
        ]);
        $change = ['schema' => 'hydrobox.control-authority-change.v1', 'site_key' => $site,
            'device_key' => $value['device_key'], 'actuator_key' => $value['actuator_key'],
            'change_uuid' => $value['authority_change_uuid'], 'previous_change_uuid' => null,
            'mode' => 'automatic', 'reason' => 'initialized', 'command_uuid' => null,
            'occurred_at' => '2026-11-03T14:00:00.000Z', 'hold_ms' => 0];
        app(ControlAuthorityRepository::class)->register($change);

        return $change;
    }

    public static function timedIntent(array $value, int $durationMs = 1000): array
    {
        unset($value['target_state']);

        return [...$value, 'schema' => AutomationRegistration::TIMED_SCHEMA,
            'command_key' => 'run_for', 'duration_ms' => $durationMs];
    }

    public static function intervene(array $initial): array
    {
        $intent = json_decode(file_get_contents(base_path('docs/sync/local-command/v1/golden_registrations.json')), true, flags: JSON_THROW_ON_ERROR)['valid'][0]['registration'];
        $intent['command_uuid'] = (string) Str::uuid();
        $intent['actuator_key'] = $initial['actuator_key'];
        $intent['admitted_at'] = '2026-11-03T15:00:00.000Z';
        app(LocalCommandRegistrationRepository::class)->register($initial['site_key'], $initial['device_key'], $intent);
        $change = [...$initial, 'change_uuid' => (string) Str::uuid(), 'previous_change_uuid' => $initial['change_uuid'],
            'mode' => 'local', 'reason' => 'local_command', 'command_uuid' => $intent['command_uuid'],
            'occurred_at' => '2026-11-03T15:00:00.000Z', 'hold_ms' => 300_000];
        app(ControlAuthorityRepository::class)->register($change);

        return $change;
    }
}
