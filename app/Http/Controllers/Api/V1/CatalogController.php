<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiV1Response;
use App\Repositories\Core\CatalogRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CatalogController extends Controller
{
    public function __construct(private readonly CatalogRepository $catalogs) {}

    public function crops(Request $request): JsonResponse
    {
        return ApiV1Response::success($request, $this->catalogs->crops());
    }

    public function sensors(Request $request): JsonResponse
    {
        return ApiV1Response::success($request, $this->catalogs->sensors());
    }

    public function actuators(Request $request): JsonResponse
    {
        return ApiV1Response::success($request, $this->catalogs->actuators());
    }

    public function nutrients(Request $request): JsonResponse
    {
        return ApiV1Response::success($request, $this->catalogs->nutrients());
    }

    public function sensorRanges(Request $request, string $site_key, string $crop_key): JsonResponse
    {
        $ranges = $this->catalogs->sensorRanges($crop_key);

        if ($ranges === null) {
            return ApiV1Response::problem(
                $request,
                404,
                'resource.not_found',
                'Resource not found',
                'The requested crop was not found.',
            );
        }

        return ApiV1Response::success($request, $ranges);
    }
}
