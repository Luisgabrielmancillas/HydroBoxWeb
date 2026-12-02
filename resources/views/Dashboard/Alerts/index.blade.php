@php
    $statuses = ['open' => 'Abiertas', 'acknowledged' => 'Confirmadas', 'resolved' => 'Resueltas'];
    $severities = ['critical' => 'Crítica', 'warning' => 'Advertencia', 'info' => 'Informativa'];
    $field = 'w-full rounded-lg border-slate-300 bg-white text-sm text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100';
    $action = 'inline-flex min-h-10 items-center justify-center gap-2 rounded-lg border border-slate-300 px-3 text-sm font-semibold text-slate-800 hover:bg-slate-100 dark:border-slate-700 dark:text-slate-100 dark:hover:bg-slate-800';
@endphp
<x-app-layout title="Alertas | HydroBox">
    <div class="min-h-screen bg-slate-50 px-4 py-6 dark:bg-slate-950 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-7xl space-y-5">
            <x-workspace-hero title="Alertas del sistema" icon="ri-notification-3-line" tone="rose"
                description="Consulta los incidentes del cultivo y confirma los que ya revisaste. El sistema conserva el historial y registra cuándo se resuelve cada alerta.">
                <div class="flex flex-wrap items-center gap-2">
                    @if (!$unavailable)
                        <span class="rounded-full bg-rose-100 px-3 py-1.5 text-sm font-semibold text-rose-800 dark:bg-rose-950 dark:text-rose-200">
                            {{ $openCount }} {{ $openCount === 1 ? 'abierta' : 'abiertas' }}
                        </span>
                    @endif
                    <a href="{{ route('alerts.index', $filters) }}" class="{{ $action }}"><i class="ri-refresh-line" aria-hidden="true"></i> Actualizar</a>
                    @if ($openCount > 0)
                        @can('acknowledge-alerts')
                            <form method="post" action="{{ route('alerts.acknowledge-open', $filters) }}"
                                onsubmit="return confirm('¿Marcar todas las alertas abiertas como leídas, incluidas las que quedan fuera de los filtros actuales?')">
                                @csrf
                                <input type="hidden" name="idempotency_key" value="{{ \Illuminate\Support\Str::uuid() }}">
                                <button type="submit" class="{{ $action }}"><i class="ri-check-double-line" aria-hidden="true"></i> Marcar todas como leídas</button>
                            </form>
                        @endcan
                    @endif
                </div>
            </x-workspace-hero>

            @if ($unavailable)
                <p role="alert" class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm font-semibold text-rose-900 dark:border-rose-900 dark:bg-rose-950 dark:text-rose-200">
                    No se pudieron consultar las alertas. Intenta actualizar en unos momentos.
                </p>
            @else
                <form method="get" action="{{ route('alerts.index') }}" aria-label="Filtros de alertas"
                    class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
                    <label class="min-w-36 flex-1 space-y-1 text-sm font-semibold text-slate-700 sm:max-w-52 dark:text-slate-200">
                        <span>Estado</span>
                        <select name="status_key" class="{{ $field }}">
                            <option value="">Todos</option>
                            @foreach ($statuses as $key => $label)
                                <option value="{{ $key }}" @selected(($filters['status_key'] ?? '') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="min-w-36 flex-1 space-y-1 text-sm font-semibold text-slate-700 sm:max-w-52 dark:text-slate-200">
                        <span>Gravedad</span>
                        <select name="severity" class="{{ $field }}">
                            <option value="">Todas</option>
                            @foreach ($severities as $key => $label)
                                <option value="{{ $key }}" @selected(($filters['severity'] ?? '') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button type="submit" class="{{ $action }}"><i class="ri-filter-3-line" aria-hidden="true"></i> Filtrar</button>
                    @if ($filters)
                        <a href="{{ route('alerts.index') }}" class="{{ $action }}">Limpiar filtros</a>
                    @endif
                </form>

                @if ($alerts)
                    @php($canAcknowledge = auth()->user()->can('acknowledge-alerts'))
                    <ul class="grid gap-4 lg:grid-cols-2" aria-label="Historial de alertas">
                        @foreach ($alerts as $alert)
                            @include('Dashboard.Alerts._card')
                        @endforeach
                    </ul>
                @else
                    <p class="rounded-xl border border-slate-200 bg-white p-5 text-slate-700 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300">
                        {{ $filters || !$firstPage ? 'No hay alertas que coincidan en esta página.' : 'Todavía no hay alertas registradas.' }}
                    </p>
                @endif

                @if (!$firstPage || $nextCursor)
                    <nav class="flex flex-wrap justify-between gap-3" aria-label="Páginas de alertas">
                        @if (!$firstPage)
                            <a href="{{ route('alerts.index', $filters) }}" class="{{ $action }}">Primera página</a>
                        @endif
                        @if ($nextCursor)
                            <a href="{{ route('alerts.index', $filters + ['cursor' => $nextCursor]) }}" class="{{ $action }} ms-auto">Siguiente página <i class="ri-arrow-right-line" aria-hidden="true"></i></a>
                        @endif
                    </nav>
                @endif
            @endif
        </div>
    </div>
</x-app-layout>
