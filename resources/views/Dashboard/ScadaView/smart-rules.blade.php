<x-app-layout title="Reglas inteligentes | HydroBox">
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold text-slate-900 dark:text-white">Reglas inteligentes</h1>
                <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">Consulta las condiciones y acciones configuradas para el sitio.</p>
            </div>
            <nav class="flex flex-wrap gap-4" aria-label="Reglas inteligentes">
                <a class="underline" href="{{ route('scada.index') }}">Volver a SCADA</a>
                <a class="underline" href="{{ route('scada.automations.index') }}">Automatizaciones</a>
                @can('manage-automation-definitions')
                    <a class="font-semibold underline" href="{{ route('scada.smart-rules.create') }}">Nueva regla</a>
                @endcan
            </nav>
        </div>
    </x-slot>

    <div class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
        @include('Dashboard.ScadaView._definition-feedback')
        <div data-scada-definition-list>
            @include('Dashboard.ScadaView._smart-rule-list')
            @include('Dashboard.ScadaView._definition-pagination', ['index' => 'scada.smart-rules'])
        </div>
    </div>
</x-app-layout>
