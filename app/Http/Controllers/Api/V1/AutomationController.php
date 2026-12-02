<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\CreateAutomationRequest;
use App\Http\Requests\Api\V1\PatchAutomationRequest;
use App\Http\Responses\ApiV1Response;
use App\Repositories\Core\AutomationRepository;
use App\Services\ApiV1Idempotency;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;

class AutomationController extends Controller
{
    public function __construct(
        private readonly AutomationRepository $automations,
        private readonly ApiV1Idempotency $idempotency,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = $this->pageQuery($request);
        $page = $this->automations->page($query['limit'], $query['cursor']);

        return ApiV1Response::success($request, $page['items'], 200, $page);
    }

    public function store(CreateAutomationRequest $request, string $site_key): JsonResponse
    {
        $key = $this->idempotencyKey($request);
        if ($key instanceof JsonResponse) {
            return $key;
        }

        return $this->idempotency->execute(
            $request,
            $site_key,
            'automations.create',
            $key,
            $request->validated(),
            fn (): array => ['data' => $this->automations->create($request->validated()), 'status' => 201],
        );
    }

    public function show(Request $request, string $site_key, string $rule_uuid): JsonResponse
    {
        $rule = $this->automations->find($rule_uuid);
        if ($rule === null) {
            return ApiV1Response::problem($request, 404, 'resource.not_found', 'Resource not found', 'The requested automation was not found.');
        }

        return ApiV1Response::success($request, $rule)->header('ETag', '"'.$rule['version'].'"');
    }

    public function update(PatchAutomationRequest $request, string $site_key, string $rule_uuid): JsonResponse
    {
        if ($request->validated() === []) {
            return ApiV1Response::problem($request, 422, 'request.validation_failed', 'Validation failed', 'At least one field is required.');
        }
        $version = $this->ifMatch($request);
        if ($version instanceof JsonResponse) {
            return $version;
        }
        $rule = $this->automations->update($rule_uuid, $version, $request->validated());
        if ($rule === null) {
            return ApiV1Response::problem($request, 404, 'resource.not_found', 'Resource not found', 'The requested automation was not found.');
        }

        return ApiV1Response::success($request, $rule)->header('ETag', '"'.$rule['version'].'"');
    }

    public function destroy(Request $request, string $site_key, string $rule_uuid): Response
    {
        $version = $this->ifMatch($request);
        if ($version instanceof JsonResponse) {
            return $version;
        }
        if (! $this->automations->delete($rule_uuid, $version)) {
            return ApiV1Response::problem($request, 404, 'resource.not_found', 'Resource not found', 'The requested automation was not found.');
        }

        return response()->noContent();
    }

    public function executions(Request $request): JsonResponse
    {
        $query = $this->pageQuery($request, executions: true);
        $page = $this->automations->executionPage(
            $query['limit'], $query['cursor'], $query['rule_uuid'], $query['projection'] === 'history',
        );

        return ApiV1Response::success($request, $page['items'], 200, $page);
    }

    private function pageQuery(Request $request, bool $executions = false): array
    {
        $rules = [
            'cursor' => ['sometimes', 'string', 'max:512'],
            'limit' => ['sometimes', 'integer', 'between:1,100'],
        ];
        if ($executions) {
            $rules['rule_uuid'] = ['sometimes', 'required', 'uuid'];
            $rules['projection'] = ['sometimes', 'required', 'string', 'in:history'];
        }
        $validator = Validator::make($request->query(), $rules);
        if ($validator->fails()) {
            throw new \App\Exceptions\ApiV1Exception(422, 'request.validation_failed', 'Validation failed', 'One or more query fields are invalid.', $validator->errors()->toArray());
        }
        $validated = $validator->validated();

        return ['cursor' => $validated['cursor'] ?? null, 'limit' => (int) ($validated['limit'] ?? 50)]
            + ($executions ? [
                'rule_uuid' => isset($validated['rule_uuid']) ? strtolower($validated['rule_uuid']) : null,
                'projection' => $validated['projection'] ?? null,
            ] : []);
    }

    private function idempotencyKey(Request $request): string|JsonResponse
    {
        $key = (string) $request->header('Idempotency-Key');
        if (! preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $key)) {
            return ApiV1Response::problem($request, 422, 'request.validation_failed', 'Validation failed', 'Idempotency-Key must be a UUID.', ['Idempotency-Key' => ['Idempotency-Key must be a UUID.']]);
        }

        return $key;
    }

    private function ifMatch(Request $request): int|JsonResponse
    {
        $etag = (string) $request->header('If-Match');
        if (! preg_match('/^"([1-9][0-9]*)"$/', $etag, $matches)) {
            return ApiV1Response::problem($request, 422, 'request.validation_failed', 'Validation failed', 'If-Match must contain a strong integer ETag.', ['If-Match' => ['If-Match must match "<version>".']]);
        }

        return (int) $matches[1];
    }
}
