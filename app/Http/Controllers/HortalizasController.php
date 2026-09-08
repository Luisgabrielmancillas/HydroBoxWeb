<?php

namespace App\Http\Controllers;

use App\Contracts\CropManagementDataSource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class HortalizasController extends Controller
{
    public function __construct(
        private readonly CropManagementDataSource $dataSource,
    ) {}

    public function index(): View
    {
        $hortalizas = $this->dataSource->crops();
        $selectedCrop = $this->dataSource->selectedCrop();
        $icons = [
            'lechuga' => 'lechuga.png',
            'espinaca' => 'espinaca.png',
            'acelga' => 'acelga.png',
            'rucula' => 'rucula.png',
            'albahaca' => 'albahaca.png',
            'mostaza' => 'mostaza.png',
        ];

        return view('Dashboard.HortalizasView.hortalizas', compact(
            'hortalizas',
            'icons',
            'selectedCrop',
        ));
    }

    public function cambiar(Request $request): RedirectResponse
    {
        $available = $this->dataSource->crops()->pluck('value')->all();
        $validated = $request->validate([
            'crop' => ['required', 'string', Rule::in($available)],
        ]);

        $this->dataSource->select($validated['crop']);

        return redirect()->back()->with(
            'success',
            'El ciclo activo se actualizó correctamente.',
        );
    }

    public function current(): JsonResponse
    {
        return response()->json($this->dataSource->selectedCrop());
    }
}
