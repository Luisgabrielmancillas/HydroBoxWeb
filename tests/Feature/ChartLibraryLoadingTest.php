<?php

use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\View;
use Illuminate\Support\HtmlString;
use Illuminate\Support\ViewErrorBag;

test('chart library is deferred once on chart pages and absent from other layouts', function () {
    $this->actingAs(User::factory()->create(['role' => 'admin']));
    View::share('errors', new ViewErrorBag);
    $pages = [
        [view('layouts.app', ['slot' => new HtmlString('<p>Panel</p>')]), 0],
        [view('dashboard', ['selectedCrop' => null]), 1],
        [view('Dashboard.HistoryView.history', [
            'initialSensor' => 'all', 'initialRange' => 'week', 'tableRange' => 'week',
            'selectedCrop' => null, 'allCrops' => [],
            'items' => new LengthAwarePaginator([], 0, 15),
        ]), 1],
    ];
    foreach ($pages as [$view, $expected]) {
        $html = $view->render();
        preg_match_all('~<script\b[^>]*\bsrc="[^"]*/chart\.js[^"]*"[^>]*>~', $html, $scripts);
        expect($scripts[0])->toHaveCount($expected);
        foreach ($scripts[0] as $script) {
            expect($script)->toMatch('/\bdefer\b/');
        }
    }
});
