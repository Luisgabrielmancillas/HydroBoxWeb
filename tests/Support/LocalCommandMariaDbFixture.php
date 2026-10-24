<?php

namespace Tests\Support;

use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Test-only connection: never infer a host/password from an application .env. */
final class LocalCommandMariaDbFixture
{
    public static function connect(int $port, string $marker): Connection
    {
        if (! app()->environment('testing') || $port < 1 || $port > 65535
            || preg_match('/^[0-9a-f-]{36}$/D', $marker) !== 1) {
            throw new RuntimeException('An explicit disposable fixture is required.');
        }
        config(['database.connections.local_registration_test' => [
            'driver' => 'mysql', 'host' => '127.0.0.1', 'port' => $port,
            'database' => 'hydrobox', 'username' => 'root', 'password' => '',
            'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'strict' => true,
        ]]);
        DB::purge('local_registration_test');
        $db = DB::connection('local_registration_test');
        if ($db->table('fixture_guard')->value('marker') !== $marker) {
            throw new RuntimeException('Disposable database ownership check failed.');
        }
        config(['hydrobox.core_connection' => 'local_registration_test',
            'hydrobox.core_site_key' => 'university-lab', 'hydrobox.core_device_key' => 'edge_main',
            'hydrobox_mqtt_v1.enabled' => true, 'hydrobox_mqtt_v1.device_key' => 'edge_main']);
        CarbonImmutable::setTestNow('2026-10-24T12:00:01.123Z');

        return $db;
    }
}
