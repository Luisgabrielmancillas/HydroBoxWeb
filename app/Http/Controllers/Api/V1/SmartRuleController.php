<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiV1Exception;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SmartRuleDefinitionRequest;
use App\Http\Responses\ApiV1Response;
use App\Repositories\Core\SmartRuleRepository;
use App\Services\ApiV1Idempotency;
use App\Support\ApiV1\SmartRuleInput;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;

final class SmartRuleController extends Controller
{
    public function __construct(private readonly SmartRuleRepository $rules, private readonly ApiV1Idempotency $idempotency) {}

    public function index(Request $request, string $site_key): JsonResponse
    {
        $validator = Validator::make($request->query(), ['limit' => ['sometimes', 'integer', 'between:1,100'], 'cursor' => ['sometimes', 'required', 'string', 'max:512']]);
        if ($validator->fails() || array_diff(array_keys($request->query()), ['limit', 'cursor']) !== []) {
            throw new ApiV1Exception(422, 'request.validation_failed', 'Validation failed', 'Invalid list query.');
        }
        $page = $this->rules->page($site_key, (int) ($request->query('limit', 50)), $request->query('cursor'));

        return ApiV1Response::success($request, $page['items'], 200, $page);
    }

    public function show(Request $request, string $site_key, string $rule_uuid): JsonResponse
    {
        $rule = $this->rules->find($rule_uuid);

        return $rule === null ? $this->notFound($request) : ApiV1Response::success($request, $rule)->header('ETag', '"'.$rule['version'].'"');
    }

    public function store(SmartRuleDefinitionRequest $request, string $site_key): JsonResponse
    {
        $key = (string) $request->header('Idempotency-Key');
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/Di', $key) !== 1) {
            throw new ApiV1Exception(422, 'request.validation_failed', 'Validation failed', 'Idempotency-Key must be a UUID.');
        }
        $payload = SmartRuleInput::normalize($request->validated());

        return $this->idempotency->execute($request, $site_key, 'smart-rules.create', $key, $payload,
            fn (): array => ['data' => $this->rules->create($payload), 'status' => 201]);
    }

    public function update(SmartRuleDefinitionRequest $request, string $site_key, string $rule_uuid): JsonResponse
    {
        if ($request->validated() === []) {
            throw new ApiV1Exception(422, 'request.validation_failed', 'Validation failed', 'At least one field is required.');
        }
        $rule = $this->rules->mutate($rule_uuid, $this->version($request), $request->validated());

        return $rule === null ? $this->notFound($request) : ApiV1Response::success($request, $rule)->header('ETag', '"'.$rule['version'].'"');
    }

    public function destroy(Request $request, string $site_key, string $rule_uuid): Response
    {
        if ($this->rules->mutate($rule_uuid, $this->version($request), null) === null) {
            return $this->notFound($request);
        }

        return response()->noContent();
    }

    private function version(Request $request): int
    {
        $etag = (string) $request->header('If-Match');
        if (preg_match('/^"([1-9][0-9]{0,9})"$/D', $etag, $match) !== 1 || (int) $match[1] > 4294967295) {
            throw new ApiV1Exception(422, 'request.validation_failed', 'Validation failed', 'If-Match must contain a strong Core integer version.');
        }

        return (int) $match[1];
    }

    private function notFound(Request $request): JsonResponse
    {
        return ApiV1Response::problem($request, 404, 'resource.not_found', 'Resource not found', 'The requested Smart Rule was not found.');
    }
}
