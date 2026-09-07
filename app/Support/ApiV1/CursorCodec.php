<?php

namespace App\Support\ApiV1;

use App\Exceptions\ApiV1Exception;

final class CursorCodec
{
    public static function encode(array $payload): string
    {
        $json = json_encode($payload, JSON_THROW_ON_ERROR);
        $encoded = self::base64UrlEncode($json);
        $signature = hash_hmac('sha256', $encoded, self::key());

        return $encoded.'.'.$signature;
    }

    public static function decode(?string $cursor): ?array
    {
        if ($cursor === null) {
            return null;
        }

        $parts = explode('.', $cursor, 2);
        if (count($parts) !== 2) {
            throw self::invalid();
        }

        [$encoded, $signature] = $parts;
        $expected = hash_hmac('sha256', $encoded, self::key());
        if (! hash_equals($expected, $signature)) {
            throw self::invalid();
        }

        $decoded = self::base64UrlDecode($encoded);
        $payload = json_decode($decoded, true);
        if (! is_array($payload)) {
            throw self::invalid();
        }

        return $payload;
    }

    private static function key(): string
    {
        return (string) config('app.key');
    }

    private static function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private static function base64UrlDecode(string $value): string
    {
        $padding = strlen($value) % 4;
        if ($padding !== 0) {
            $value .= str_repeat('=', 4 - $padding);
        }

        $decoded = base64_decode(strtr($value, '-_', '+/'), true);
        if ($decoded === false) {
            throw self::invalid();
        }

        return $decoded;
    }

    private static function invalid(): ApiV1Exception
    {
        return new ApiV1Exception(
            422,
            'request.validation_failed',
            'Validation failed',
            'The cursor is invalid or no longer usable.',
            ['cursor' => ['The cursor is invalid or no longer usable.']],
        );
    }
}
