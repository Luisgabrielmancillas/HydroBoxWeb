<?php

namespace App\Services\History;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class HistoryChartBuilder
{
    private const SENSORS = [
        'humedad' => ['label' => 'Humedad', 'column' => 'hum_value'],
        'temp_ambiente' => ['label' => 'Temp. ambiente', 'column' => 'tam_value'],
        'ph' => ['label' => 'pH', 'column' => 'ph_value'],
        'orp' => ['label' => 'ORP', 'column' => 'ce_value'],
        'temp_agua' => ['label' => 'Temp. agua', 'column' => 'tagua_value'],
        'ultrasonico' => ['label' => 'Ultrasónico', 'column' => 'us_value'],
    ];

    /** @param Collection<int, object> $records */
    public function interactive(Collection $records, string $sensor, string $range): array
    {
        if ($sensor === 'all' && $range === 'all') {
            return $this->averages($records, 'type');
        }

        if ($sensor === 'all') {
            return [
                'type' => 'multi-line',
                'payload' => collect(self::SENSORS)
                    ->map(fn (array $meta, string $key): array => $this->series($records, $key, $range))
                    ->values()
                    ->all(),
            ];
        }

        return $this->series($records, $sensor, $range);
    }

    /** @param Collection<int, object> $records */
    public function pdf(Collection $records, string $sensor): array
    {
        $summary = $sensor === 'all'
            ? $this->averages($records, 'mode')
            : $this->averageForSensor($records, $sensor);

        $summary['hasData'] = collect($summary['series'])
            ->contains(fn (mixed $value): bool => $value !== null);

        return $summary;
    }

    /** @param Collection<int, object> $records */
    private function averages(Collection $records, string $modeKey): array
    {
        $labels = [];
        $series = [];
        foreach (self::SENSORS as $meta) {
            $labels[] = $meta['label'];
            $series[] = $this->average($records, $meta['column']);
        }

        return [$modeKey => 'bar', 'labels' => $labels, 'series' => $series];
    }

    /** @param Collection<int, object> $records */
    private function averageForSensor(Collection $records, string $sensor): array
    {
        $meta = self::SENSORS[$sensor] ?? null;
        if ($meta === null) {
            return ['mode' => 'bar', 'labels' => [], 'series' => []];
        }

        return [
            'mode' => 'bar',
            'labels' => [$meta['label']],
            'series' => [$this->average($records, $meta['column'])],
        ];
    }

    /** @param Collection<int, object> $records */
    private function series(Collection $records, string $sensor, string $range): array
    {
        $meta = self::SENSORS[$sensor] ?? null;
        abort_if($meta === null, 400, 'Sensor inválido');

        if ($range === 'all') {
            return ['type' => 'line', 'label' => $meta['label'], 'labels' => [], 'series' => []];
        }

        $groups = $records
            ->sortBy('fecha')
            ->groupBy(fn (object $row): string => $this->groupKey($row->fecha, $range));
        $labels = [];
        $values = [];
        foreach ($groups as $rows) {
            $first = CarbonImmutable::instance($rows->first()->fecha);
            $labels[] = $this->groupLabel($first, $range);
            $values[] = $this->average($rows, $meta['column']);
        }

        return ['type' => 'line', 'label' => $meta['label'], 'labels' => $labels, 'series' => $values];
    }

    private function groupKey(mixed $date, string $range): string
    {
        $value = CarbonImmutable::instance($date);

        return match ($range) {
            'week' => $value->format('Y-m-d'),
            'month' => $value->startOfWeek()->format('Y-m-d'),
            'semester' => $value->format('Y-m'),
            'year' => sprintf('%s-%02d', $value->format('Y'), intdiv($value->month - 1, 2) * 2 + 1),
            default => abort(400, 'Rango inválido'),
        };
    }

    private function groupLabel(CarbonImmutable $date, string $range): string
    {
        return match ($range) {
            'week' => $date->format('d M'),
            'month' => $date->startOfWeek()->format('M d').' – '.$date->endOfWeek()->format('M d'),
            'semester' => $date->isoFormat('MMM YYYY'),
            'year' => $this->biMonthLabel($date),
            default => abort(400, 'Rango inválido'),
        };
    }

    private function biMonthLabel(CarbonImmutable $date): string
    {
        $month = intdiv($date->month - 1, 2) * 2 + 1;
        $start = $date->setMonth($month)->startOfMonth();

        return $start->isoFormat('MMM').' – '.$start->addMonth()->isoFormat('MMM');
    }

    /** @param Collection<int, object> $records */
    private function average(Collection $records, string $column): ?float
    {
        $values = $records
            ->map(fn (object $row): mixed => $row->{$column})
            ->filter(fn (mixed $value): bool => $value !== null)
            ->values();

        return $values->isEmpty() ? null : round((float) $values->avg(), 2);
    }
}
