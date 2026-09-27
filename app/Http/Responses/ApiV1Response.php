<?php

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class ApiV1Response
{
    public static function requestId(Request $request): string
    {
        $requestId = $request->attributes->get('hydrobox_request_id');

        if (! is_string($requestId) || ! Str::isUuid($requestId)) {
            $requestId = (string) Str::uuid();
            $request->attributes->set('hydrobox_request_id', $requestId);
        }

        return $requestId;
    }

    public static function success(
        Request $request,
        mixed $data,
        int $status = 200,
        ?array $page = null,
    ): JsonResponse {
        $meta = [
            'api_version' => '1',
            'request_id' => self::requestId($request),
        ];

        if ($page !== null) {
            $meta['has_more'] = (bool) $page['has_more'];
            $meta['next_cursor'] = $page['next_cursor'];
            if (isset($page['revision'])) {
                $meta['revision'] = (string) $page['revision'];
            }
        }

        return response()->json(
            ['data' => $data, 'meta' => $meta],
            $status,
            ['X-Request-Id' => $meta['request_id']],
        );
    }

    public static function problem(
        Request $request,
        int $status,
        string $code,
        string $title,
        string $detail,
        array $errors = [],
    ): JsonResponse {
        $body = [
            'type' => 'https://hydrobox.invalid/problems/'.$code,
            'title' => $title,
            'status' => $status,
            'code' => $code,
            'detail' => $detail,
            'instance' => '/'.$request->path(),
            'request_id' => self::requestId($request),
        ];

        if ($errors !== []) {
            $body['errors'] = $errors;
        }

        return response()->json(
            $body,
            $status,
            [
                'Content-Type' => 'application/problem+json',
                'X-Request-Id' => $body['request_id'],
            ],
        );
    }
}
