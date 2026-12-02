<?php

namespace App\Http\Controllers;

use App\Contracts\CropStatusDataSource;

class ComparacionController extends Controller
{
    public function __construct(
        private readonly CropStatusDataSource $dataSource,
    ) {}

    public function index()
    {
        $snapshot = $this->dataSource->snapshot();

        return view('Dashboard.ComparacionView.comparacion', [
            'selectedCrop' => $snapshot['selected_crop'],
            'ranges' => $snapshot['ranges'],
            'measurements' => $snapshot['measurements'],
            'latest' => $snapshot['latest'],
        ]);
    }

    public function block()
    {
        $snapshot = $this->dataSource->snapshot();

        return view('Dashboard.ComparacionView._cards-block', [
            'ranges' => $snapshot['ranges'],
            'measurements' => $snapshot['measurements'],
            'latest' => $snapshot['latest'],
        ]);
    }
}
