<?php

namespace App\Services\History;

use App\Contracts\HistoryDataSource;
use App\Models\RegistroMediciones;
use App\Models\SeleccionHortalizas;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class LegacyHistoryDataSource implements HistoryDataSource
{
    public function selectedCrop(): ?object
    {
        $crop = SeleccionHortalizas::where('seleccion', 1)->orderByDesc('fecha')->first();

        return $crop === null ? null : $this->presentCrop($crop);
    }

    public function crops(): array
    {
        return SeleccionHortalizas::orderBy('nombre')->get()
            ->map(fn (object $crop): object => $this->presentCrop($crop))
            ->all();
    }

    public function records(string $range, ?string $crop): Collection
    {
        return $this->query($range, $crop)->orderByDesc('fecha')->get();
    }

    public function page(string $range, string $crop, int $page, int $perPage): LengthAwarePaginator
    {
        return $this->query($range, $crop)->orderByDesc('fecha')
            ->paginate($perPage, ['*'], 'page', $page);
    }

    private function query(string $range, ?string $crop)
    {
        $query = RegistroMediciones::query();
        if ($crop !== null) {
            $query->where('id_hortaliza', (int) $crop);
        }

        $to = CarbonImmutable::now(config('app.timezone'));
        $from = match ($range) {
            'week' => $to->subDays(6)->startOfDay(),
            'month' => $to->subWeeks(3)->startOfDay(),
            'semester' => $to->subMonths(5)->startOfMonth(),
            'year' => $to->subMonths(11)->startOfMonth(),
            'all' => null,
            default => abort(400, 'Rango inválido'),
        };

        return $from === null ? $query : $query->between($from, $to);
    }

    private function presentCrop(object $crop): object
    {
        return (object) ['value' => (string) $crop->id_hortaliza, 'nombre' => $crop->nombre];
    }
}
