<?php

namespace App\Services\History;

use App\Contracts\HistoryDataSource;
use App\Repositories\Core\CatalogRepository;
use App\Repositories\Core\CycleRepository;
use App\Repositories\Core\TelemetryRepository;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;

class CoreHistoryDataSource implements HistoryDataSource
{
    private const SENSOR_COLUMNS = [
        'air_humidity' => 'hum_value',
        'air_temperature' => 'tam_value',
        'ph' => 'ph_value',
        'orp' => 'ce_value',
        'water_temperature' => 'tagua_value',
        'water_level' => 'us_value',
    ];

    public function __construct(
        private readonly CycleRepository $cycles,
        private readonly CatalogRepository $catalogs,
        private readonly TelemetryRepository $telemetry,
    ) {}

    public function selectedCrop(): ?object
    {
        $cycle = $this->cycles->page(1, null, true)['items'][0] ?? null;
        if ($cycle === null) {
            return null;
        }

        $crop = collect($this->catalogs->crops())->firstWhere('crop_key', $cycle['crop_key']);

        return (object) [
            'value' => $cycle['crop_key'],
            'crop_key' => $cycle['crop_key'],
            'cycle_uuid' => $cycle['cycle_uuid'],
            'nombre' => $crop['name'] ?? $cycle['crop_key'],
        ];
    }

    public function crops(): array
    {
        return collect($this->catalogs->crops())
            ->map(fn (array $crop): object => (object) [
                'value' => $crop['crop_key'],
                'crop_key' => $crop['crop_key'],
                'nombre' => $crop['name'],
            ])
            ->all();
    }

    public function records(string $range, ?string $crop): Collection
    {
        [$from, $to] = $this->utcBounds($range);

        return collect($this->telemetry->historyForCrop($crop, $from, $to))
            ->map(fn (array $record): object => $this->present($record));
    }

    public function page(string $range, string $crop, int $page, int $perPage): LengthAwarePaginator
    {
        [$from, $to] = $this->utcBounds($range);
        $offset = ($page - 1) * $perPage;
        $items = collect($this->telemetry->historyForCrop($crop, $from, $to, $perPage, $offset))
            ->map(fn (array $record): object => $this->present($record));
        $total = $this->telemetry->historyCountForCrop($crop, $from, $to);

        return new LengthAwarePaginator($items, $total, $perPage, $page, [
            'path' => Paginator::resolveCurrentPath(),
            'pageName' => 'page',
        ]);
    }

    private function present(array $record): object
    {
        $values = array_fill_keys(array_values(self::SENSOR_COLUMNS), null);
        foreach (self::SENSOR_COLUMNS as $sensorKey => $column) {
            if (array_key_exists($sensorKey, $record['readings'])) {
                $values[$column] = (float) $record['readings'][$sensorKey];
            }
        }

        return (object) array_merge($values, [
            'event_uuid' => $record['event_uuid'],
            'crop_key' => $record['crop_key'],
            'fecha' => CarbonImmutable::parse($record['captured_at'])
                ->timezone(config('app.timezone')),
        ]);
    }

    /** @return array{?string, ?string} */
    private function utcBounds(string $range): array
    {
        $to = CarbonImmutable::now(config('app.timezone'));
        $from = match ($range) {
            'week' => $to->subDays(6)->startOfDay(),
            'month' => $to->subWeeks(3)->startOfDay(),
            'semester' => $to->subMonths(5)->startOfMonth(),
            'year' => $to->subMonths(11)->startOfMonth(),
            'all' => null,
            default => abort(400, 'Rango inválido'),
        };

        return [
            $from?->utc()->format('Y-m-d H:i:s.u'),
            $range === 'all' ? null : $to->utc()->format('Y-m-d H:i:s.u'),
        ];
    }
}
