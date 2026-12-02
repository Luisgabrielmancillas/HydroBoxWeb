<?php

namespace App\Http\Controllers;

use App\Contracts\DashboardDataSource;

class DashboardController extends Controller
{
    public function __construct(
        private readonly DashboardDataSource $dataSource,
    ) {}

    /** Vista principal del dashboard */
    public function index()
    {
        return view('dashboard', [
            'selectedCrop' => $this->dataSource->selectedCrop(),
        ]);
    }

    /** Último registro (para tarjetas y gauges) */
    public function getLatestData()
    {
        $latest = $this->dataSource->latestData();
        if ($latest === null) {
            return response()->json(['error' => 'No data found'], 404);
        }

        return response()->json($latest);
    }

    /** Datos para gráficas, solo de la hortaliza seleccionada */
    public function getChartData()
    {
        return response()->json($this->dataSource->chartData());
    }
}
