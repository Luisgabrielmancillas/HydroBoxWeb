<?php

namespace App\Http\Controllers;

use App\Exceptions\ApiV1Exception;
use App\Repositories\Core\AlertRepository;
use App\Services\AcknowledgeOpenAlerts;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;

final class AlertViewController extends Controller
{
    private const FILTERS = [
        'status_key' => ['nullable', 'string', 'in:open,acknowledged,resolved'],
        'severity' => ['nullable', 'string', 'in:info,warning,critical'],
    ];

    public function __construct(private readonly AlertRepository $alerts) {}

    public function index(Request $request): Response
    {
        $query = $this->validatedQuery($request, [
            'cursor' => ['nullable', 'string', 'max:512'],
        ]);
        $cursor = $query['cursor'] ?? null;
        $filters = array_filter(array_intersect_key($query, self::FILTERS));
        $unavailable = false;
        $openCount = null;

        try {
            $page = $this->alerts->page(20, $cursor, $filters['status_key'] ?? null, $filters['severity'] ?? null);
            $openCount = $this->alerts->openCount();
        } catch (ApiV1Exception $exception) {
            abort($exception->status, 'El enlace de paginación de alertas ya no es válido.');
        } catch (QueryException $exception) {
            report($exception);
            $unavailable = true;
            $page = ['items' => [], 'next_cursor' => null];
        }

        return response()->view('Dashboard.Alerts.index', [
            'alerts' => $page['items'],
            'nextCursor' => $page['next_cursor'],
            'firstPage' => $cursor === null,
            'filters' => $filters,
            'unavailable' => $unavailable,
            'openCount' => $openCount,
        ], $unavailable ? 503 : 200)->header('Cache-Control', 'private, no-store');
    }

    public function openCount(): JsonResponse
    {
        return response()->json(['open' => $this->alerts->openCount()])
            ->header('Cache-Control', 'private, no-store');
    }

    public function acknowledge(Request $request, string $uuid): RedirectResponse
    {
        $filters = array_filter($this->validatedQuery($request));
        $key = $request->validate(['idempotency_key' => ['required', 'uuid']])['idempotency_key'];
        $redirect = redirect()->route('alerts.index', $filters);

        try {
            $this->alerts->acknowledge(strtolower($uuid), strtolower($request->user()->api_uuid), strtolower($key));
        } catch (ApiV1Exception $exception) {
            if ($exception->status === 409) {
                return $redirect->with('error', 'La alerta cambió de estado o esta solicitud ya se utilizó. Revisa su estado actual.');
            }

            abort($exception->status, 'No se pudo confirmar la alerta.');
        }

        return $redirect->with('success', 'Alerta confirmada.');
    }

    public function acknowledgeOpen(Request $request, AcknowledgeOpenAlerts $action): RedirectResponse
    {
        $filters = array_filter($this->validatedQuery($request));
        $key = $request->validate(['idempotency_key' => ['required', 'uuid']])['idempotency_key'];
        $count = $action->execute($request, config('hydrobox.core_site_key'), $key)->getData()->data->acknowledged_count;
        $message = match ($count) {
            0 => 'No quedan alertas abiertas por marcar.',
            1 => 'Se marcó una alerta como leída.',
            default => "Se marcaron {$count} alertas como leídas.",
        };

        return redirect()->route('alerts.index', $filters)->with('success', $message);
    }

    private function validatedQuery(Request $request, array $extra = []): array
    {
        $validator = Validator::make($request->query(), self::FILTERS + $extra);
        abort_if($validator->fails(), 422, 'Los filtros de alertas no son válidos.');

        return $validator->validated();
    }
}
