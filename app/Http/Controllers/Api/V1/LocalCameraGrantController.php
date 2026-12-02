<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiV1Exception;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiV1Response;
use App\Services\Camera\LocalCameraGrantService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class LocalCameraGrantController extends Controller
{
    public function __construct(private readonly LocalCameraGrantService $grants) {}

    public function issue(Request $request, string $site_key): JsonResponse
    {
        $body = $this->body($request, false);

        return ApiV1Response::success($request,
            $this->grants->issue($request->user(), $site_key, $body['device_key'], $body['challenge']), 201)
            ->header('Cache-Control', 'no-store');
    }

    public function verify(Request $request, string $site_key): JsonResponse
    {
        $body = $this->body($request, true);

        return ApiV1Response::success($request,
            $this->grants->verify($site_key, $body['device_key'], $body['challenge'], $body['grant']))
            ->header('Cache-Control', 'no-store');
    }

    private function body(Request $request, bool $verification): array
    {
        $fields = $verification ? ['device_key', 'challenge', 'grant'] : ['device_key', 'challenge'];
        $body = $request->all();
        if (! $request->isJson() || strlen($request->getContent()) > 4096
            || count($body) !== count($fields) || array_diff($fields, array_keys($body)) !== []) {
            $this->invalid();
        }
        foreach ($fields as $key) {
            if (! is_string($body[$key])) {
                $this->invalid();
            }
        }
        if (preg_match('/^[a-z][a-z0-9_-]{2,63}$/D', $body['device_key']) !== 1
            || preg_match('/^[0-9a-f]{64}$/D', $body['challenge']) !== 1
            || ($verification && (strlen($body['grant']) < 20 || strlen($body['grant']) > 3072))) {
            $this->invalid();
        }

        return $body;
    }

    private function invalid(): never
    {
        throw new ApiV1Exception(422, 'request.validation_failed', 'Validation failed', 'Invalid local camera request.');
    }
}
