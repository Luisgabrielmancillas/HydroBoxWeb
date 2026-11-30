<x-app-layout title="Comparación | HydroBox">
    <x-slot name="header">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.25em] view-tone-indigo view-accent">
                    HydroBox
                </p>
                <h2 class="text-2xl font-bold tracking-tight text-slate-900 dark:text-white">
                    Comparación de parámetros
                </h2>
            </div>

            <span class="inline-flex w-fit items-center gap-2 rounded-full border border-emerald-200 bg-emerald-50 px-4 py-2 text-sm font-semibold text-emerald-700 shadow-xs dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-300">
                <span class="h-2 w-2 rounded-full bg-emerald-500"></span>
                Hortaliza seleccionada:
                @if(!empty($selectedCrop))
                    <b>{{ $selectedCrop->nombre }}</b>
                @else
                    <b>No hay</b>
                @endif
            </span>
        </div>
    </x-slot>

    <section class="min-h-screen bg-slate-50 px-4 py-6 dark:bg-slate-950 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-7xl space-y-6">

            <x-workspace-hero tone="indigo" icon="ri-bar-chart-2-line" :wide-extras="true"
                title="Última medición vs rangos óptimos"
                description="Esta vista compara la lectura más reciente de cada sensor contra los límites configurados para la hortaliza seleccionada. Los valores óptimos, cercanos al límite y fuera de rango se resaltan para facilitar la toma de decisiones.">
                <div class="grid grid-cols-3 gap-2 sm:gap-3">
                    <div class="rounded-2xl border border-emerald-200 bg-emerald-50 p-2.5 text-center sm:p-4 dark:border-emerald-500/30 dark:bg-emerald-500/10">
                        <p class="text-2xl font-black text-emerald-600 dark:text-emerald-300">OK</p>
                        <p class="mt-1 text-xs font-bold uppercase tracking-wide text-emerald-700 dark:text-emerald-300">
                            Óptimo
                        </p>
                    </div>

                    <div class="rounded-2xl border border-amber-200 bg-amber-50 p-2.5 text-center sm:p-4 dark:border-amber-500/30 dark:bg-amber-500/10">
                        <p class="text-2xl font-black text-amber-600 dark:text-amber-300">!</p>
                        <p class="mt-1 text-xs font-bold uppercase tracking-wide text-amber-700 dark:text-amber-300">
                            Límite
                        </p>
                    </div>

                    <div class="rounded-2xl border border-rose-200 bg-rose-50 p-2.5 text-center sm:p-4 dark:border-rose-500/30 dark:bg-rose-500/10">
                        <p class="text-2xl font-black text-rose-600 dark:text-rose-300">AL</p>
                        <p class="mt-1 text-xs font-bold uppercase tracking-wide text-rose-700 dark:text-rose-300">
                            Alerta
                        </p>
                    </div>
                </div>
            </x-workspace-hero>

            {{-- Bloque que se refresca cada 10 segundos --}}
            <div id="comparison-block" class="transition-opacity duration-200">
                @include('Dashboard.ComparacionView._cards-block', [
                    'ranges' => $ranges,
                    'measurements' => $measurements,
                    'latest' => $latest,
                ])
            </div>

        </div>
    </section>

    @push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const block = document.getElementById('comparison-block');
            if (!block) return;

            const url = @json(route('comparacion.block'));
            let isRefreshing = false;

            async function refreshComparison() {
                if (isRefreshing) return;

                try {
                    isRefreshing = true;

                    const response = await fetch(url, {
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest'
                        }
                    });

                    if (!response.ok) return;

                    const html = await response.text();

                    if (html.trim() && block.innerHTML.trim() !== html.trim()) {
                        block.classList.add('opacity-60');
                        block.innerHTML = html;

                        window.setTimeout(() => {
                            block.classList.remove('opacity-60');
                        }, 120);
                    }
                } catch (e) {
                    console.error('Error actualizando comparación:', e);
                } finally {
                    isRefreshing = false;
                }
            }

            setInterval(refreshComparison, 10000);
        });
    </script>
    @endpush
</x-app-layout>
