<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiV1Exception;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiV1Response;
use App\Services\Auth\AdminAccountService;
use App\Services\Auth\OwnProfileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

final class AdminAccountController extends Controller
{
    public function __construct(private readonly AdminAccountService $accounts) {}

    public function index(Request $request, string $site_key): JsonResponse
    {
        $filters = $request->query();
        $validator = Validator::make($filters, ['limit' => ['sometimes', 'integer', 'between:1,100'],
            'cursor' => ['sometimes', 'required', 'string', 'max:512'], 'q' => ['sometimes', 'string', 'max:100'],
            'role_key' => ['sometimes', Rule::in(['administrator', 'operator'])],
            'status_key' => ['sometimes', Rule::in(['active', 'inactive', 'requested'])]]);
        if ($validator->fails() || array_diff(array_keys($filters), ['limit', 'cursor', 'q', 'role_key', 'status_key']) !== []) {
            throw new ApiV1Exception(422, 'request.validation_failed', 'Validation failed', 'Invalid account list query.');
        }
        ksort($filters);
        $page = $this->accounts->page($request->user(), $site_key, $filters);

        return ApiV1Response::success($request, $page['items'], 200, $page)->header('Cache-Control', 'no-store');
    }

    public function show(Request $request, string $site_key, string $user_uuid): JsonResponse
    {
        $user = $this->accounts->read($request->user(), $site_key, $user_uuid);

        return ApiV1Response::success($request, $this->accounts->present($user))
            ->withHeaders(['ETag' => OwnProfileService::etag($user), 'Cache-Control' => 'no-store']);
    }

    public function store(Request $request, string $site_key): JsonResponse
    {
        try {
            $result = $this->accounts->create($request->user(), $site_key, (string) $request->header('Idempotency-Key'), $request->all());
        } catch (ValidationException $error) {
            return ApiV1Response::problem($request, 422, 'request.validation_failed', 'Validation failed', 'One or more account fields are invalid.', $error->errors());
        }
        $user = $result['user'];
        $location = '/api/v1/sites/'.rawurlencode($site_key).'/users/'.$user->api_uuid;
        if ($result['already_completed']) {
            return ApiV1Response::problem($request, 409, 'account.creation_already_completed', 'Account creation already completed',
                'Read the account at Location. This operation key cannot create another account or change credentials.')
                ->withHeaders(['Location' => $location, 'Cache-Control' => 'no-store']);
        }

        return ApiV1Response::success($request, $this->accounts->present($user), 201)
            ->withHeaders(['Location' => $location, 'ETag' => OwnProfileService::etag($user), 'Cache-Control' => 'no-store']);
    }

    public function update(Request $request, string $site_key, string $user_uuid): Response
    {
        $etag = $this->precondition($request);
        try {
            $user = $this->accounts->update($request->user(), $site_key, $user_uuid, $etag, $request->all());
        } catch (ValidationException $error) {
            return $this->invalid($request, $error);
        }

        return ApiV1Response::success($request, $this->accounts->present($user))
            ->withHeaders(['ETag' => OwnProfileService::etag($user), 'Cache-Control' => 'no-store']);
    }

    public function destroy(Request $request, string $site_key, string $user_uuid): Response
    {
        $etag = $this->precondition($request);
        if ($request->all() !== []) {
            throw new ApiV1Exception(422, 'request.validation_failed', 'Validation failed', 'Account deactivation accepts no body or query fields.');
        }
        try {
            $this->accounts->deactivate($request->user(), $site_key, $user_uuid, $etag);
        } catch (ValidationException $error) {
            return $this->invalid($request, $error);
        }

        return $this->noContent($request);
    }

    public function password(Request $request, string $site_key, string $user_uuid): Response
    {
        $etag = $this->precondition($request);
        try {
            $this->accounts->resetPassword($request->user(), $site_key, $user_uuid, $etag, $request->all());
        } catch (ValidationException $error) {
            return $this->invalid($request, $error);
        }

        return $this->noContent($request);
    }

    private function precondition(Request $request): string
    {
        $etag = (string) $request->header('If-Match');
        if (preg_match('/^"([0-9a-f-]{36}):([1-9][0-9]{0,9})"$/D', $etag, $match) !== 1 || (int) $match[2] > 4294967295) {
            throw new ApiV1Exception(422, 'request.validation_failed', 'Validation failed', 'If-Match must contain the strong account ETag returned by GET.');
        }

        return $etag;
    }

    private function invalid(Request $request, ValidationException $error): Response
    {
        return ApiV1Response::problem($request, 422, 'request.validation_failed', 'Validation failed', 'One or more account fields are invalid.', $error->errors());
    }

    private function noContent(Request $request): Response
    {
        return response()->noContent(204, ['X-Request-Id' => ApiV1Response::requestId($request), 'Cache-Control' => 'no-store']);
    }
}
