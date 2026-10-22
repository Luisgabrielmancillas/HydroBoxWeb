@php
    $start = ($items->currentPage() - 1) * $items->perPage();

    $estadoBadge = function ($estado) {
        return match ($estado) {
            'Activo' => 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-500/30',
            'Inactivo' => 'bg-slate-100 text-slate-700 ring-1 ring-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:ring-slate-700',
            'Solicitado' => 'bg-sky-50 text-sky-700 ring-1 ring-sky-200 dark:bg-sky-500/10 dark:text-sky-300 dark:ring-sky-500/30',
            default => 'bg-slate-100 text-slate-700 ring-1 ring-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:ring-slate-700',
        };
    };

    $estadoDot = function ($estado) {
        return match ($estado) {
            'Activo' => 'bg-emerald-500',
            'Inactivo' => 'bg-slate-400',
            'Solicitado' => 'bg-sky-500',
            default => 'bg-slate-400',
        };
    };

    $avatarClass = function ($estado) {
        return match ($estado) {
            'Activo' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300',
            'Inactivo' => 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300',
            'Solicitado' => 'bg-sky-100 text-sky-700 dark:bg-sky-500/15 dark:text-sky-300',
            default => 'bg-violet-100 text-violet-700 dark:bg-violet-500/15 dark:text-violet-300',
        };
    };

    $initials = function ($name) {
        $name = trim((string) $name);

        if ($name === '') return 'U';

        $parts = preg_split('/\s+/', $name);
        $first = mb_substr($parts[0] ?? 'U', 0, 1);
        $second = mb_substr($parts[1] ?? '', 0, 1);

        return mb_strtoupper($first . $second);
    };
@endphp

@forelse($items as $i => $u)
    <tr class="transition hover:bg-slate-50 dark:hover:bg-slate-950/50">
        <td class="whitespace-nowrap px-4 py-4 text-center text-sm font-black text-slate-700 dark:text-slate-200">
            {{ $start + $i + 1 }}
        </td>

        <td class="px-4 py-4">
            <div class="flex items-center gap-3">
                <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl text-sm font-black {{ $avatarClass($u->estado) }}">
                    {{ $initials($u->name) }}
                </div>

                <div class="min-w-0">
                    <p class="truncate text-sm font-black text-slate-900 dark:text-white">
                        {{ $u->name }}
                    </p>
                    <p class="mt-0.5 text-xs font-semibold text-slate-400">
                        Usuario registrado
                    </p>
                </div>
            </div>
        </td>

        <td class="px-4 py-4">
            <div class="max-w-[280px] truncate text-sm font-semibold text-slate-600 dark:text-slate-300">
                {{ $u->email }}
            </div>
        </td>

        <td class="whitespace-nowrap px-4 py-4 text-center">
            <span class="inline-flex items-center gap-2 rounded-full px-3 py-1.5 text-xs font-black {{ $estadoBadge($u->estado) }}">
                <span class="h-2 w-2 rounded-full {{ $estadoDot($u->estado) }}"></span>
                {{ $u->estado }}
            </span>
        </td>

        <td class="whitespace-nowrap px-4 py-4 text-center">
            <div class="inline-flex items-center justify-center gap-2">
                @if ($u->estado === 'Solicitado')
                    <x-button-accept :action="route('gestion.accept', $u)"
                                     :itemId="$u->id"
                                     tituloModal="Confirmar solicitud"
                                     :messageAlert="'¿Aceptar a <b>'.e($u->name).'</b>?'" />

                    <x-button-trash :action="route('gestion.reject', $u)"
                                    :itemId="$u->id"
                                    tituloModal="Rechazar solicitud"
                                    :messageAlert="'¿Rechazar la solicitud y desactivar el acceso de <b>'.e($u->name).'</b>, conservando su identidad e historial?'" />
                @elseif ($u->estado === 'Activo')
                    <x-button-cancel :action="route('gestion.suspend', $u)"
                                     :itemId="$u->id"
                                     tituloModal="Suspender usuario"
                                     :messageAlert="'¿Suspender a <b>'.e($u->name).'</b>?'" />
                @elseif ($u->estado === 'Inactivo')
                    <x-button-accept :action="route('gestion.activate', $u)"
                                     :itemId="$u->id"
                                     tituloModal="Activar usuario"
                                     :messageAlert="'¿Activar a <b>'.e($u->name).'</b>?'" />
                @endif
            </div>
        </td>
    </tr>
@empty
    <tr>
        <td colspan="5" class="px-4 py-12 text-center">
            <div class="mx-auto max-w-md">
                <div class="mx-auto mb-4 flex h-14 w-14 items-center justify-center rounded-2xl bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-300">
                    👤
                </div>

                <p class="text-sm font-black text-slate-700 dark:text-slate-200">
                    No hay usuarios que coincidan con los filtros.
                </p>

                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                    Cambia el estado seleccionado o intenta con otro nombre de búsqueda.
                </p>
            </div>
        </td>
    </tr>
@endforelse
