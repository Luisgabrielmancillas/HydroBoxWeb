@php
    $start = ($items->currentPage() - 1) * $items->perPage();

    $fmt = function ($value, $unit = '') {
        if ($value === null || $value === '') return '—';

        $number = rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');

        return trim($number . ' ' . $unit);
    };
@endphp

@forelse($items as $i => $row)
    <tr class="transition hover:bg-slate-50 dark:hover:bg-slate-950/50">
        <td class="whitespace-nowrap px-4 py-3 text-sm font-black text-slate-700 dark:text-slate-200">
            {{ $start + $i + 1 }}
        </td>

        <td class="whitespace-nowrap px-4 py-3 text-sm font-semibold text-slate-600 dark:text-slate-300">
            {{ $fmt($row->hum_value, '%') }}
        </td>

        <td class="whitespace-nowrap px-4 py-3 text-sm font-semibold text-slate-600 dark:text-slate-300">
            {{ $fmt($row->tam_value, '°C') }}
        </td>

        <td class="whitespace-nowrap px-4 py-3 text-sm font-semibold text-slate-600 dark:text-slate-300">
            {{ $fmt($row->ph_value) }}
        </td>

        <td class="whitespace-nowrap px-4 py-3 text-sm font-semibold text-slate-600 dark:text-slate-300">
            {{ $fmt($row->ce_value, 'mV') }}
        </td>

        <td class="whitespace-nowrap px-4 py-3 text-sm font-semibold text-slate-600 dark:text-slate-300">
            {{ $fmt($row->tagua_value, '°C') }}
        </td>

        <td class="whitespace-nowrap px-4 py-3 text-sm font-semibold text-slate-600 dark:text-slate-300">
            {{ $fmt($row->us_value, 'cm') }}
        </td>

        <td class="whitespace-nowrap px-4 py-3 text-sm">
            @if($row->fecha)
                <div class="font-black text-slate-800 dark:text-slate-100">
                    {{ optional($row->fecha)->format('d/m/Y') }}
                </div>
                <div class="text-xs font-semibold text-slate-400">
                    {{ optional($row->fecha)->format('H:i') }}
                </div>
            @else
                <span class="text-slate-400">—</span>
            @endif
        </td>
    </tr>
@empty
    <tr>
        <td colspan="8" class="px-4 py-12 text-center">
            <div class="mx-auto max-w-md">
                <div class="mx-auto mb-4 flex h-14 w-14 items-center justify-center rounded-2xl bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-300">
                    —
                </div>

                <p class="text-sm font-black text-slate-700 dark:text-slate-200">
                    No hay registros para este rango.
                </p>

                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                    Cambia el filtro de fechas o espera a que se registren nuevas mediciones.
                </p>
            </div>
        </td>
    </tr>
@endforelse