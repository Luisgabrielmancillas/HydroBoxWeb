<?php

namespace App\Security;

use Illuminate\Contracts\Config\Repository as ConfigRepository;
use LogicException;

final class ProductionSecurityBaseline
{
    public function __construct(private readonly ConfigRepository $config) {}

    /**
     * @return list<string>
     */
    public function violations(): array
    {
        $violations = [];

        if ((bool) $this->config->get('app.debug')) {
            $violations[] = 'APP_DEBUG must be false';
        }
        if (trim((string) $this->config->get('app.key')) === '') {
            $violations[] = 'APP_KEY must not be empty';
        }

        $appUrl = trim((string) $this->config->get('app.url'));
        if (! str_starts_with(mb_strtolower($appUrl), 'https://')) {
            $violations[] = 'APP_URL must use HTTPS';
        }

        if ($this->config->get('session.secure') !== true) {
            $violations[] = 'SESSION_SECURE_COOKIE must be true';
        }
        if ($this->config->get('session.http_only') !== true) {
            $violations[] = 'SESSION_HTTP_ONLY must be true';
        }
        if ($this->config->get('session.encrypt') !== true) {
            $violations[] = 'SESSION_ENCRYPT must be true';
        }
        if (! in_array($this->config->get('session.same_site'), ['lax', 'strict'], true)) {
            $violations[] = 'SESSION_SAME_SITE must be lax or strict';
        }
        if ($this->config->get('hydrobox.web_domain_source') !== 'core') {
            $violations[] = 'HYDROBOX_WEB_DOMAIN_SOURCE must be core';
        }

        $defaultConnection = (string) $this->config->get('database.default');
        $coreConnection = (string) $this->config->get('hydrobox.core_connection');
        foreach (array_unique([$defaultConnection, $coreConnection]) as $connection) {
            if ($connection === '') {
                $violations[] = 'database connection name must not be empty';

                continue;
            }

            $prefix = "database.connections.{$connection}";
            $driver = (string) $this->config->get("{$prefix}.driver");
            if (! in_array($driver, ['mysql', 'mariadb'], true)) {
                continue;
            }

            $host = trim((string) $this->config->get("{$prefix}.host"));
            $socket = trim((string) $this->config->get("{$prefix}.unix_socket"));
            $sslCa = trim((string) $this->config->get("{$prefix}.ssl_ca"));
            if (! $this->isLocalHost($host) && $socket === '' && $sslCa === '') {
                $violations[] = "{$connection} remote DB requires a CA";
            }
        }

        if ((bool) $this->config->get('hydrobox_mqtt_v1.enabled', false)) {
            foreach (['host', 'client_id', 'ca_file', 'cert_file', 'key_file'] as $key) {
                if (trim((string) $this->config->get("hydrobox_mqtt_v1.{$key}")) === '') {
                    $violations[] = "MQTT v1 {$key} must not be empty";
                }
            }
            if ((int) $this->config->get('hydrobox_mqtt_v1.port') < 1) {
                $violations[] = 'MQTT v1 port must be valid';
            }
        }

        if ((bool) $this->config->get('hydrobox.camera.enabled', false)) {
            $relayUrl = trim((string) $this->config->get('hydrobox.camera.relay_base_url'));
            if (! str_starts_with(mb_strtolower($relayUrl), 'https://')) {
                $violations[] = 'Camera relay URL must use HTTPS';
            }
            if (mb_strlen((string) $this->config->get('hydrobox.camera.signing_key')) < 32) {
                $violations[] = 'Camera signing key must contain at least 32 characters';
            }
            if ((int) $this->config->get('hydrobox.camera.session_ttl_seconds') < 30
                || (int) $this->config->get('hydrobox.camera.session_ttl_seconds') > 900) {
                $violations[] = 'Camera session TTL must be between 30 and 900 seconds';
            }
            if ((int) $this->config->get('hydrobox.camera.max_sessions_per_user') < 1
                || (int) $this->config->get('hydrobox.camera.max_sessions_per_user') > 10) {
                $violations[] = 'Camera per-user session limit must be between 1 and 10';
            }
        }

        return $violations;
    }

    public function assertSatisfied(): void
    {
        $violations = $this->violations();
        if ($violations !== []) {
            throw new LogicException(
                'Unsafe production configuration: '.implode('; ', $violations),
            );
        }
    }

    private function isLocalHost(string $host): bool
    {
        return in_array(mb_strtolower($host), ['127.0.0.1', '::1', 'localhost'], true);
    }
}
