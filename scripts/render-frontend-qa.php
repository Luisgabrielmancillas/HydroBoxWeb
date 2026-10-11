<?php

// Opt-in static QA only: no real environment file, DB, session or media transport.
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ViewErrorBag;

$repo = dirname(__DIR__);
$output = $argv[1] ?? '';
$kind = $argv[2] ?? '';
if (!is_dir($output) || !in_array($kind, ['baseline', 'candidate'], true)) {
    throw new RuntimeException('Provide an existing isolated QA directory and baseline/candidate.');
}
foreach (['APP_ENV' => 'testing', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:',
    'APP_CONFIG_CACHE' => $output.'/no-config.php', 'SESSION_DRIVER' => 'array',
    'CACHE_STORE' => 'array', 'QUEUE_CONNECTION' => 'sync'] as $key => $value) {
    putenv($key.'='.$value);
    $_ENV[$key] = $_SERVER[$key] = $value;
}
require $repo.'/vendor/autoload.php';
$app = require $repo.'/bootstrap/app.php';
$app->useEnvironmentPath($output.'/empty-environment');
$app->loadEnvironmentFrom('disabled');
$app->make(Kernel::class)->bootstrap();
config()->set('database.default', 'sqlite');
config()->set('database.connections.sqlite.database', ':memory:');
config()->set('session.driver', 'array');
config()->set('view.compiled', $output.'/compiled');
if (!is_dir($output.'/compiled')) mkdir($output.'/compiled', 0700, true);
Vite::useHotFile($output.'/no-vite-hot');
URL::forceRootUrl('http://127.0.0.1:8765');
view()->share('errors', new ViewErrorBag());
$request = Illuminate\Http\Request::create('http://127.0.0.1:8765/qa');
$request->setLaravelSession(app('session')->driver());
$app->instance('request', $request);
$snapshot = [
    'selected_crop' => (object) ['nombre' => 'Lechuga QA', 'crop_key' => 'lettuce'],
    'ranges' => ['ph' => ['min' => 5.5, 'max' => 6.5, 'unit' => 'pH', 'label' => 'pH']],
    'measurements' => ['ph' => 6, 'temp_ambiente' => 21, 'humedad' => 68,
        'temp_agua' => 20, 'orp' => 350, 'ultrasonico' => 15],
    'latest' => null, 'measurement_key' => 'qa-synthetic', 'actuators' => [],
];
$pages = [
    'login' => ['auth.login', []],
    'register' => ['auth.register', []],
    'landing' => ['welcome', ['selectedCrop' => $snapshot['selected_crop'], 'ranges' => $snapshot['ranges'],
        'measurements' => $snapshot['measurements'], 'latest' => null]],
    'dashboard' => ['dashboard', ['selectedCrop' => $snapshot['selected_crop']]],
    'comparison' => ['Dashboard.ComparacionView.comparacion', [
        'selectedCrop' => $snapshot['selected_crop'], 'ranges' => $snapshot['ranges'],
        'measurements' => $snapshot['measurements'], 'latest' => null]],
    'history' => ['Dashboard.HistoryView.history', [
        'selectedCrop' => null, 'initialSensor' => 'all', 'initialRange' => 'week',
        'tableRange' => 'week', 'items' => new Illuminate\Pagination\LengthAwarePaginator([], 0, 15),
        'allCrops' => []]],
    'users' => ['Dashboard.GestionUsuariosView.gestion', [
        'selectedCrop' => $snapshot['selected_crop'], 'filters' => [],
        'items' => new Illuminate\Pagination\LengthAwarePaginator([], 0, 15)]],
    'crops' => ['Dashboard.HortalizasView.hortalizas', [
        'selectedCrop' => $snapshot['selected_crop'], 'hortalizas' => collect([
            (object) ['nombre' => 'Lechuga', 'value' => 'lettuce', 'seleccion' => true, 'config_sensores' => collect()],
            (object) ['nombre' => 'Espinaca', 'value' => 'spinach', 'seleccion' => false, 'config_sensores' => collect()],
        ])]],
];
foreach (['admin', 'usuario'] as $role) {
    $pages['scada-'.$role] = ['Dashboard.ScadaView.scada', [
        'selectedCrop' => $snapshot['selected_crop'], 'scadaSnapshot' => $snapshot,
        'actuatorStates' => [], 'controlMode' => 'core', 'legacyControlEnabled' => false,
        'canControlActuators' => $role === 'admin', 'canViewCamera' => true,
        'cameraRelayOrigin' => 'https://media.example.invalid',
    ]];
}
foreach ($pages as $name => [$view, $data]) {
    $role = str_ends_with($name, 'usuario') ? 'usuario' : 'admin';
    Auth::setUser(new User(['name' => 'HydroBox QA', 'email' => 'qa@example.invalid', 'role' => $role]));
    $html = view($view, $data)->render();
    $legacy = str_contains($html, '/css/styles.css')
        ? '<link rel="stylesheet" href="/static/css/styles.css">' : '';
    // Strip all executable business code and external styles from static review pages.
    $html = preg_replace('~<script\b[^>]*>.*?</script>~is', '', $html);
    $html = preg_replace('~<link\b[^>]*>~i', '', $html);
    $html = preg_replace('~\son[a-z]+="[^"]*"~i', '', $html);
    $html = preg_replace_callback('~<form\b([^>]*)>~i', fn ($m) => '<form'
        .preg_replace('~\s(?:action|method)="[^"]*"~i', '', $m[1]).' onsubmit="return false">', $html);
    $html = str_replace('</head>', $legacy.'<link rel="stylesheet" href="/'.$kind.'.css"></head>', $html);
    if ($kind === 'baseline') {
        // Reverse only the reviewed utility equivalences for v3 comparison.
        $equivalences = ['backdrop-blur-xs' => 'backdrop-blur-sm', 'drop-shadow-xs' => 'drop-shadow-sm',
            'shadow-xs' => 'shadow-sm', 'blur-xs' => 'blur-sm', 'rounded-xs' => 'rounded-sm',
            'outline-hidden' => 'outline-none', 'shrink-0' => 'flex-shrink-0',
            'backdrop-blur-sm' => 'backdrop-blur', 'drop-shadow-sm' => 'drop-shadow',
            'shadow-sm' => 'shadow', 'blur-sm' => 'blur', 'rounded-sm' => 'rounded', 'ring-3' => 'ring'];
        $html = preg_replace_callback('/(?<![\w-])(backdrop-blur-xs|drop-shadow-xs|shadow-xs|blur-xs|rounded-xs|outline-hidden|shrink-0|backdrop-blur-sm|drop-shadow-sm|shadow-sm|blur-sm|rounded-sm|ring-3)(?![\w-])/',
            fn ($match) => $equivalences[$match[0]], $html);
    }
    foreach (['light', 'dark'] as $theme) {
        $themed = preg_replace('~<html\b[^>]*>~i', '<html lang="es" class="'.$theme.'">', $html);
        file_put_contents($output.'/'.$kind.'-'.$name.'-'.$theme.'.html', $themed);
    }
}
echo 'PASS: '.count($pages).' real Blade pages, 2 themes; static/synthetic '.$kind." QA.\n";
