<?php

namespace App\Http\Controllers;

use App\Contracts\HistoryDataSource;
use App\Services\History\HistoryChartBuilder;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;

class HistoryController extends Controller
{
    private const SENSORS = 'required|in:all,humedad,temp_ambiente,temp_agua,ph,orp,ultrasonico';

    private const RANGES = 'required|in:all,week,month,semester,year';

    public function __construct(
        private readonly HistoryDataSource $dataSource,
        private readonly HistoryChartBuilder $charts,
    ) {}

    public function index(Request $request)
    {
        $validated = $request->validate([
            'sensor' => 'sometimes|in:all,humedad,temp_ambiente,temp_agua,ph,orp,ultrasonico',
            'range' => 'sometimes|in:all,week,month,semester,year',
            'tableRange' => 'sometimes|in:all,week,month,semester,year',
        ]);
        $selectedCrop = $this->dataSource->selectedCrop();
        $tableRange = $validated['tableRange'] ?? 'week';
        $items = $selectedCrop === null
            ? $this->emptyPage(15, $request->integer('page', 1))
            : $this->dataSource->page(
                $tableRange,
                $selectedCrop->value,
                max(1, $request->integer('page', 1)),
                15,
            );

        return view('Dashboard.HistoryView.history', [
            'initialSensor' => $validated['sensor'] ?? 'all',
            'initialRange' => $validated['range'] ?? 'week',
            'tableRange' => $tableRange,
            'items' => $items->withQueryString(),
            'selectedCrop' => $selectedCrop,
            'allCrops' => $this->dataSource->crops(),
        ]);
    }

    public function exportPdf(Request $request)
    {
        $crops = collect($this->dataSource->crops());
        $validated = $request->validate([
            'crop' => ['required', Rule::in(array_merge(['all'], $crops->pluck('value')->all()))],
            'sensor' => self::SENSORS,
            'range' => self::RANGES,
            'tableRange' => self::RANGES,
        ]);

        if ($validated['sensor'] !== 'all' && $validated['range'] === 'all') {
            return back()->withErrors([
                'range' => 'El rango "Todos" solo se puede usar cuando el sensor es "Todos los sensores".',
            ])->withInput();
        }

        $crop = $validated['crop'] === 'all' ? null : $validated['crop'];
        $chartData = $this->charts->pdf(
            $this->dataSource->records($validated['range'], $crop),
            $validated['sensor'],
        );
        $tableItems = $this->dataSource->records($validated['tableRange'], $crop);
        $cropLabel = $validated['crop'] === 'all'
            ? 'Todas las hortalizas'
            : $crops->firstWhere('value', $validated['crop'])->nombre;

        $pdf = Pdf::loadView('Dashboard.HistoryView.pdf.history-pdf', [
            'projectName' => 'HydroBox',
            'cropLabel' => $cropLabel,
            'sensorLabel' => $this->sensorLabel($validated['sensor']),
            'rangeLabel' => $this->rangeLabel($validated['range']),
            'tableRangeLabel' => $this->rangeLabel($validated['tableRange']),
            'chartData' => $chartData,
            'tableItems' => $tableItems,
            'generatedAt' => now(),
        ])->setPaper('a4', 'portrait');

        return $pdf->download('HydroBox_Historial_'.now()->format('Ymd_His').'.pdf');
    }

    public function data(Request $request)
    {
        $validated = $request->validate([
            'sensor' => 'sometimes|in:all,humedad,temp_ambiente,temp_agua,ph,orp,ultrasonico',
            'range' => 'sometimes|in:all,week,month,semester,year',
        ]);
        $sensor = $validated['sensor'] ?? 'all';
        $range = $validated['range'] ?? 'week';
        abort_if($sensor !== 'all' && $range === 'all', 422, 'Rango inválido para el sensor.');

        $crop = $this->dataSource->selectedCrop();
        $records = $crop === null
            ? collect()
            : $this->dataSource->records($range, $crop->value);

        return response()->json($this->charts->interactive($records, $sensor, $range));
    }

    public function table(Request $request)
    {
        $validated = $request->validate([
            'tableRange' => 'sometimes|in:all,week,month,semester,year',
        ]);
        $range = $validated['tableRange'] ?? 'week';
        $page = max(1, $request->integer('page', 1));
        $crop = $this->dataSource->selectedCrop();
        $items = $crop === null
            ? $this->emptyPage(15, $page)
            : $this->dataSource->page($range, $crop->value, $page, 15);
        $items->withQueryString();

        return response()->json([
            'tbody' => view('Dashboard.HistoryView.partials.tables.tbody', compact('items'))->render(),
            'pagination' => view('Dashboard.HistoryView.partials.tables.pagination', compact('items'))->render(),
        ]);
    }

    private function sensorLabel(string $sensor): string
    {
        return [
            'all' => 'Todos los sensores',
            'humedad' => 'Humedad',
            'temp_ambiente' => 'Temperatura del aire',
            'temp_agua' => 'Temperatura del agua',
            'ph' => 'pH',
            'orp' => 'ORP',
            'ultrasonico' => 'Ultrasónico',
        ][$sensor];
    }

    private function rangeLabel(string $range): string
    {
        return [
            'all' => 'Todos',
            'week' => 'Última semana',
            'month' => 'Último mes',
            'semester' => 'Último semestre',
            'year' => 'Último año',
        ][$range];
    }

    private function emptyPage(int $perPage, int $page): LengthAwarePaginator
    {
        return new LengthAwarePaginator([], 0, $perPage, max(1, $page), [
            'path' => request()->url(),
            'pageName' => 'page',
        ]);
    }
}
