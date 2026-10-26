<?php

namespace App\Http\Controllers;

use App\Contracts\CropManagementDataSource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class WelcomeController extends Controller
{
    private const PRESENTATION_KEYS = [
        'air_temperature' => 'temp_ambiente',
        'air_humidity' => 'humedad',
        'ph' => 'ph',
        'water_temperature' => 'temp_agua',
        'orp' => 'orp',
        'water_level' => 'ultrasonico',
    ];

    private const GUIDE_KEYS = [
        'ph' => 'ph',
        'orp' => 'orp',
        'water_temperature' => 'temp_agua',
    ];

    public function __construct(
        private readonly CropManagementDataSource $dataSource,
    ) {}

    public function index(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }

        $crops = $this->dataSource->crops();
        $selectedCrop = $this->dataSource->selectedCrop();
        $selectedCatalog = $selectedCrop === null
            ? null
            : $crops->firstWhere('value', $selectedCrop->value);
        $ranges = $selectedCatalog === null
            ? []
            : $selectedCatalog->config_sensores
                ->filter(fn (object $range): bool => isset(self::PRESENTATION_KEYS[$range->sensor_key]))
                ->mapWithKeys(fn (object $range): array => [
                    self::PRESENTATION_KEYS[$range->sensor_key] => [
                        'min' => $range->valor_min_acept,
                        'max' => $range->valor_max_acept,
                        'unit' => $range->unit_symbol === 'pH' ? '' : ' '.$range->unit_symbol,
                    ],
                ])
                ->all();

        $guide = $crops->mapWithKeys(function (object $crop): array {
            $ranges = ['ph' => null, 'orp' => null, 'temp_agua' => null];
            foreach ($crop->config_sensores as $range) {
                $key = self::GUIDE_KEYS[$range->sensor_key] ?? null;
                if ($key !== null) {
                    $ranges[$key] = $this->formatRange($range);
                }
            }

            return [$crop->value => $ranges];
        })->all();

        return view('welcome', compact('selectedCrop', 'ranges', 'guide', 'crops'));
    }

    private function formatRange(object $range): string
    {
        $minimum = rtrim(rtrim(number_format((float) $range->valor_min_acept, 2, '.', ''), '0'), '.');
        $maximum = rtrim(rtrim(number_format((float) $range->valor_max_acept, 2, '.', ''), '0'), '.');
        $unit = $range->unit_symbol === 'pH' ? '' : ' '.$range->unit_symbol;

        return "{$minimum}–{$maximum}{$unit}";
    }
}
