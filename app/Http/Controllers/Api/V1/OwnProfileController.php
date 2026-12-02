<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiV1Exception;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\OwnProfileRequest;
use App\Http\Responses\ApiV1Response;
use App\Models\User;
use App\Services\Auth\OwnProfileService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

final class OwnProfileController extends Controller
{
    public function __construct(private readonly OwnProfileService $profiles) {}

    public function show(Request $request, string $site_key): Response
    {
        return $this->response($request, $this->profiles->read($request->user(), $site_key));
    }

    public function update(OwnProfileRequest $request, string $site_key): Response
    {
        [$uuid, $version] = $this->precondition($request);
        try {
            return $this->response($request, $this->profiles->update($request->user(), $uuid, $version, $request->validated(), $site_key));
        } catch (ValidationException $error) {
            return $this->invalid($request, $error);
        }
    }

    public function password(OwnProfileRequest $request, string $site_key): Response
    {
        [$uuid, $version] = $this->precondition($request);
        try {
            $this->profiles->changePassword($request->user(), $uuid, $version, $request->validated(), $site_key);
        } catch (ValidationException $error) {
            return $this->invalid($request, $error);
        }

        return response()->noContent(204, ['X-Request-Id' => ApiV1Response::requestId($request), 'Cache-Control' => 'no-store']);
    }

    private function response(Request $request, User $user): Response
    {
        return ApiV1Response::success($request, OwnProfileService::present($user))
            ->withHeaders(['ETag' => OwnProfileService::etag($user), 'Cache-Control' => 'no-store']);
    }

    private function precondition(Request $request): array
    {
        if (preg_match('/^"([0-9a-f-]{36}):([1-9][0-9]{0,9})"$/D', (string) $request->header('If-Match'), $match) !== 1
            || (int) $match[2] > 4294967295) {
            throw new ApiV1Exception(422, 'request.validation_failed', 'Validation failed', 'If-Match must contain the strong ETag returned by GET profile.');
        }

        return [$match[1], (int) $match[2]];
    }

    private function invalid(Request $request, ValidationException $error): Response
    {
        return ApiV1Response::problem($request, 422, 'request.validation_failed', 'Validation failed', 'One or more profile fields are invalid.', $error->errors());
    }
}
