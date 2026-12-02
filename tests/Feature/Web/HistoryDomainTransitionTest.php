<?php

use App\Contracts\HistoryDataSource;
use App\Models\User;
use App\Repositories\Core\CatalogRepository;
use App\Repositories\Core\CycleRepository;
use App\Repositories\Core\TelemetryRepository;
use App\Services\History\CoreHistoryDataSource;
use App\Services\History\HistoryChartBuilder;
use App\Services\History\LegacyHistoryDataSource;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function historyPresentationRow(
    string $capturedAt = '2026-09-07T11:30:00Z',
    ?float $humidity = null,
    ?float $ph = 0.0,
): object {
    return (object) [
        'event_uuid' => '22222222-2222-4222-8222-222222222222',
        'crop_key' => 'lettuce',
        'fecha' => CarbonImmutable::parse($capturedAt),
        'hum_value' => $humidity,
        'tam_value' => null,
        'ph_value' => $ph,
        'ce_value' => null,
        'tagua_value' => null,
        'us_value' => null,
    ];
}

function bindHistorySource(?object $selectedCrop = null, ?Collection $records = null): object
{
    $source = new class($selectedCrop, $records ?? collect()) implements HistoryDataSource
    {
        public array $calls = [];

        public function __construct(
            private readonly ?object $selected,
            private readonly Collection $values,
        ) {}

        public function selectedCrop(): ?object
        {
            return $this->selected;
        }

        public function crops(): array
        {
            return [(object) ['value' => 'lettuce', 'nombre' => 'Lechuga']];
        }

        public function records(string $range, ?string $crop): Collection
        {
            $this->calls[] = ['records', $range, $crop];

            return $this->values;
        }

        public function page(string $range, string $crop, int $page, int $perPage): LengthAwarePaginator
        {
            $this->calls[] = ['page', $range, $crop, $page, $perPage];

            return new LengthAwarePaginator(
                $this->values,
                $this->values->count(),
                $perPage,
                $page,
                ['path' => '/history'],
            );
        }
    };
    app()->instance(HistoryDataSource::class, $source);

    return $source;
}

afterEach(function () {
    CarbonImmutable::setTestNow();
});

test('Core history repository filters ranges crops and paginates deterministically', function () {
    config()->set('hydrobox.core_connection', 'sqlite');
    Schema::create('crops', function (Blueprint $table) {
        $table->increments('crop_id');
        $table->string('crop_key')->unique();
    });
    Schema::create('crop_cycles', function (Blueprint $table) {
        $table->increments('crop_cycle_id');
        $table->uuid('cycle_uuid')->unique();
    });
    Schema::create('sensors', function (Blueprint $table) {
        $table->increments('sensor_id');
        $table->string('sensor_key')->unique();
        $table->unsignedSmallInteger('display_order');
    });
    Schema::create('measurement_batches', function (Blueprint $table) {
        $table->increments('measurement_batch_id');
        $table->uuid('event_uuid')->unique();
        $table->unsignedInteger('crop_id')->nullable();
        $table->unsignedInteger('crop_cycle_id')->nullable();
        $table->string('source_key');
        $table->string('source_record_key')->nullable();
        $table->dateTime('captured_at');
        $table->dateTime('ingested_at');
    });
    Schema::create('measurement_values', function (Blueprint $table) {
        $table->unsignedInteger('measurement_batch_id');
        $table->unsignedInteger('sensor_id');
        $table->decimal('value', 12, 4);
    });

    DB::table('crops')->insert([
        ['crop_id' => 1, 'crop_key' => 'lettuce'],
        ['crop_id' => 2, 'crop_key' => 'basil'],
    ]);
    DB::table('sensors')->insert(['sensor_id' => 1, 'sensor_key' => 'ph', 'display_order' => 1]);
    foreach ([
        [1, 1, '2026-09-07 10:00:00', 0],
        [2, 1, '2026-09-07 11:00:00', 6],
        [3, 2, '2026-09-07 12:00:00', 9],
    ] as [$id, $cropId, $capturedAt, $value]) {
        DB::table('measurement_batches')->insert([
            'measurement_batch_id' => $id,
            'event_uuid' => sprintf('00000000-0000-4000-8000-%012d', $id),
            'crop_id' => $cropId,
            'crop_cycle_id' => null,
            'source_key' => 'edge_primary',
            'source_record_key' => "history-{$id}",
            'captured_at' => $capturedAt,
            'ingested_at' => $capturedAt,
        ]);
        DB::table('measurement_values')->insert([
            'measurement_batch_id' => $id,
            'sensor_id' => 1,
            'value' => $value,
        ]);
    }

    $repository = app(TelemetryRepository::class);
    $page = $repository->historyForCrop(
        'lettuce',
        '2026-09-07 09:30:00Z',
        '2026-09-07 11:30:00Z',
        1,
        1,
    );

    expect($page)->toHaveCount(1)
        ->and($page[0]['event_uuid'])->toBe('00000000-0000-4000-8000-000000000001')
        ->and($page[0]['readings']['ph'])->toBe(0.0)
        ->and($repository->historyCountForCrop(
            'lettuce',
            '2026-09-07 09:30:00Z',
            '2026-09-07 11:30:00Z',
        ))->toBe(2);
});

test('Core history maps crop keys UTC ranges and normalized readings', function () {
    config()->set('app.timezone', 'America/Mexico_City');
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-07T12:00:00Z'));

    $cycles = Mockery::mock(CycleRepository::class);
    $cycles->shouldReceive('page')->once()->with(1, null, true)->andReturn([
        'items' => [[
            'crop_key' => 'lettuce',
            'cycle_uuid' => '11111111-1111-4111-8111-111111111111',
        ]],
    ]);
    $catalogs = Mockery::mock(CatalogRepository::class);
    $catalogs->shouldReceive('crops')->once()->andReturn([
        ['crop_key' => 'lettuce', 'name' => 'Lechuga'],
    ]);
    $telemetry = Mockery::mock(TelemetryRepository::class);
    $telemetry->shouldReceive('historyForCrop')->once()->with(
        'lettuce',
        '2026-09-01 06:00:00.000000',
        '2026-09-07 12:00:00.000000',
    )->andReturn([[
        'event_uuid' => '22222222-2222-4222-8222-222222222222',
        'crop_key' => 'lettuce',
        'captured_at' => '2026-09-07T11:30:00.000000Z',
        'readings' => ['ph' => 0, 'water_level' => 42.5],
    ]]);

    $source = new CoreHistoryDataSource($cycles, $catalogs, $telemetry);
    $crop = $source->selectedCrop();
    $records = $source->records('week', $crop->value);

    expect($crop->value)->toBe('lettuce')
        ->and($crop)->not->toHaveProperty('id_hortaliza')
        ->and($records)->toHaveCount(1)
        ->and($records[0]->ph_value)->toBe(0.0)
        ->and($records[0]->us_value)->toBe(42.5)
        ->and($records[0]->hum_value)->toBeNull()
        ->and($records[0]->fecha->format('Y-m-d H:i'))->toBe('2026-09-07 05:30');
});

test('Core history pagination keeps logical identity and stable offsets', function () {
    config()->set('app.timezone', 'UTC');
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-07T12:00:00Z'));

    $telemetry = Mockery::mock(TelemetryRepository::class);
    $telemetry->shouldReceive('historyForCrop')->once()->with(
        'lettuce',
        null,
        null,
        15,
        15,
    )->andReturn([[
        'event_uuid' => '22222222-2222-4222-8222-222222222222',
        'crop_key' => 'lettuce',
        'captured_at' => '2026-09-07T11:30:00.000000Z',
        'readings' => ['air_humidity' => 0],
    ]]);
    $telemetry->shouldReceive('historyCountForCrop')->once()
        ->with('lettuce', null, null)->andReturn(16);

    $source = new CoreHistoryDataSource(
        Mockery::mock(CycleRepository::class),
        Mockery::mock(CatalogRepository::class),
        $telemetry,
    );
    $page = $source->page('all', 'lettuce', 2, 15);

    expect($page->currentPage())->toBe(2)
        ->and($page->total())->toBe(16)
        ->and($page->items()[0]->hum_value)->toBe(0.0);
});

test('history charts preserve zero missing values and chronological buckets', function () {
    $builder = new HistoryChartBuilder;
    $records = collect([
        historyPresentationRow('2026-09-06T10:00:00Z', null, 0.0),
        historyPresentationRow('2026-09-06T12:00:00Z', null, 6.0),
        historyPresentationRow('2026-09-07T12:00:00Z', null, null),
    ]);

    $summary = $builder->interactive($records, 'all', 'all');
    $line = $builder->interactive($records, 'ph', 'week');
    $emptyPdf = $builder->pdf(collect(), 'all');

    expect($summary['series'][0])->toBeNull()
        ->and($summary['series'][2])->toBe(3.0)
        ->and($line['labels'])->toBe(['06 Sep', '07 Sep'])
        ->and($line['series'])->toBe([3.0, null])
        ->and($emptyPdf['hasData'])->toBeFalse();
});

test('history page table and chart consume the injected presentation source', function () {
    $crop = (object) ['value' => 'lettuce', 'nombre' => 'Lechuga'];
    $source = bindHistorySource($crop, collect([historyPresentationRow()]));
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/history?tableRange=month')
        ->assertOk()
        ->assertSee('Lechuga')
        ->assertSee('value="lettuce"', false);
    $this->actingAs($user)
        ->getJson('/history/data?sensor=all&range=all')
        ->assertOk()
        ->assertJsonPath('type', 'bar')
        ->assertJsonPath('series.0', null)
        ->assertJsonPath('series.2', 0);
    $this->actingAs($user)
        ->getJson('/history/table?tableRange=week')
        ->assertOk()
        ->assertJsonPath('pagination', fn (string $html): bool => str_contains($html, 'flex justify-end'));

    expect($source->calls)->toContain(['page', 'month', 'lettuce', 1, 15])
        ->and($source->calls)->toContain(['records', 'all', 'lettuce'])
        ->and($source->calls)->toContain(['page', 'week', 'lettuce', 1, 15]);
});

test('history keeps explicit empty states and rejects invalid filters', function () {
    bindHistorySource();
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/history')
        ->assertOk()
        ->assertSee('No hay registros para este rango.');
    $this->actingAs($user)
        ->getJson('/history/data?sensor=unknown&range=week')
        ->assertUnprocessable();
    $this->actingAs($user)
        ->post('/history/export-pdf', [
            'crop' => 'legacy-numeric-id',
            'sensor' => 'all',
            'range' => 'week',
            'tableRange' => 'week',
        ])->assertSessionHasErrors('crop');
});

test('history PDF uses crop keys and keeps missing values absent', function () {
    $crop = (object) ['value' => 'lettuce', 'nombre' => 'Lechuga'];
    $source = bindHistorySource($crop, collect([historyPresentationRow()]));
    $document = Mockery::mock(\Barryvdh\DomPDF\PDF::class);
    $document->shouldReceive('setPaper')->once()->with('a4', 'portrait')->andReturnSelf();
    $document->shouldReceive('download')->once()->andReturn(response('pdf'));
    Pdf::shouldReceive('loadView')->once()->withArgs(
        function (string $view, array $data): bool {
            return $view === 'Dashboard.HistoryView.pdf.history-pdf'
                && $data['cropLabel'] === 'Lechuga'
                && $data['chartData']['series'][0] === null
                && $data['chartData']['series'][2] === 0.0;
        },
    )->andReturn($document);
    $user = User::factory()->create();

    $this->actingAs($user)->post('/history/export-pdf', [
        'crop' => 'lettuce',
        'sensor' => 'all',
        'range' => 'week',
        'tableRange' => 'month',
    ])->assertOk()->assertSee('pdf');

    expect($source->calls)->toContain(['records', 'week', 'lettuce'])
        ->and($source->calls)->toContain(['records', 'month', 'lettuce']);
});

test('history source selection is explicit and fails closed', function () {
    config()->set('hydrobox.web_domain_source', 'legacy');
    expect(app(HistoryDataSource::class))->toBeInstanceOf(LegacyHistoryDataSource::class);

    config()->set('hydrobox.web_domain_source', 'unexpected');
    expect(fn () => app(HistoryDataSource::class))->toThrow(InvalidArgumentException::class);
});
