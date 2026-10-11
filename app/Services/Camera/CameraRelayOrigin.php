<?php

namespace App\Services\Camera;

final class CameraRelayOrigin
{
    public static function configured(): ?string
    {
        return self::fromUrl(config('hydrobox.camera.relay_base_url'));
    }

    /** Non-secret origin for browser policy; invalid config never broadens CSP. */
    public static function fromUrl(mixed $value, bool $allowHttp = false): ?string
    {
        if (! is_string($value) || $value === '' || strlen($value) > 2048
            || preg_match('/[\x00-\x20\x7f\\\\]/', $value)) {
            return null;
        }
        try {
            $parts = parse_url($value);
        } catch (\ValueError) {
            return null;
        }
        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])
            || array_intersect(['user', 'pass', 'query', 'fragment'], array_keys($parts)) !== []) {
            return null;
        }
        $scheme = strtolower($parts['scheme']);
        $host = strtolower($parts['host']);
        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
        $ipv6 = str_starts_with($host, '[') && str_ends_with($host, ']')
            && filter_var(substr($host, 1, -1), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;
        if (! in_array($scheme, $allowHttp ? ['http', 'https'] : ['https'], true)
            || (! $ipv6 && ! preg_match('/\A[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?\z/D', $host))
            || $port < 1 || $port > 65535) {
            return null;
        }
        $defaultPort = $scheme === 'https' ? 443 : 80;

        return $scheme.'://'.$host.($port === $defaultPort ? '' : ':'.$port);
    }
}
