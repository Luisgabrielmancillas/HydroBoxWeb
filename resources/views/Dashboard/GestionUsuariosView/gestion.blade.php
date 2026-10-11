<x-app-layout title="Gestión de Usuarios | HydroBox">
    <x-slot name="header">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.25em] text-violet-600 dark:text-violet-400">
                    HydroBox
                </p>
                <h2 class="text-2xl font-bold tracking-tight text-slate-900 dark:text-white">
                    Gestión de usuarios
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

    @php
        $estadoActual = $filters['estado'] ?? request('estado', 'all');
        $busquedaActual = $filters['q'] ?? request('q', '');

        $totalUsuarios = method_exists($items, 'total')
            ? $items->total()
            : $items->count();
    @endphp

    <div class="min-h-screen bg-slate-50 px-4 py-6 text-slate-800 dark:bg-slate-950 dark:text-slate-200 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-7xl space-y-6">

            {{-- Hero --}}
            <section class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-xs dark:border-slate-800 dark:bg-slate-900">
                <div class="relative p-6 lg:p-8">
                    <div class="absolute inset-0 bg-gradient-to-br from-violet-500/10 via-transparent to-cyan-500/10"></div>

                    <div class="relative grid gap-6 lg:grid-cols-[1.25fr_0.75fr] lg:items-center">
                        <div>
                            <div class="mb-4 inline-flex items-center gap-2 rounded-full border border-violet-200 bg-violet-50 px-3 py-1 text-xs font-semibold text-violet-700 dark:border-violet-500/30 dark:bg-violet-500/10 dark:text-violet-300">
                                <span class="h-2 w-2 animate-pulse rounded-full bg-violet-500"></span>
                                Administración de accesos
                            </div>

                            <h1 class="text-3xl font-black tracking-tight text-slate-950 dark:text-white sm:text-4xl">
                                Control de usuarios del sistema
                            </h1>

                            <p class="mt-3 max-w-3xl text-sm leading-6 text-slate-600 dark:text-slate-300 sm:text-base">
                                Revisa usuarios registrados, solicitudes pendientes y cuentas suspendidas. Desde esta vista
                                puedes aceptar, rechazar, suspender o reactivar usuarios según su estado actual.
                            </p>
                        </div>

                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            {{-- <div class="rounded-2xl border border-slate-200 bg-white/80 p-4 shadow-xs backdrop-blur-sm dark:border-slate-700 dark:bg-slate-900/80">
                                <p class="text-xs font-bold uppercase tracking-[0.18em] text-slate-400">
                                    Usuarios
                                </p>
                                <p class="mt-1 text-3xl font-black text-slate-900 dark:text-white">
                                    {{ $totalUsuarios }}
                                </p>
                            </div> --}}

                            {{-- <div class="rounded-2xl border border-violet-200 bg-violet-50 p-4 shadow-xs dark:border-violet-500/30 dark:bg-violet-500/10">
                                <p class="text-xs font-bold uppercase tracking-[0.18em] text-violet-600 dark:text-violet-300">
                                    Filtro
                                </p>
                                <p class="mt-1 truncate text-2xl font-black text-violet-700 dark:text-violet-300">
                                    {{ $estadoActual === 'all' ? 'Todos' : $estadoActual }}
                                </p>
                            </div> --}}

                            <div class="sm:col-span-2 rounded-2xl border border-slate-200 bg-white/80 p-4 shadow-xs backdrop-blur-sm dark:border-slate-700 dark:bg-slate-900/80">
                                <div class="flex items-center justify-between gap-4">
                                    <div>
                                        <p class="text-xs font-bold uppercase tracking-[0.18em] text-slate-400">
                                            Acciones disponibles
                                        </p>
                                        <p class="mt-1 text-sm font-bold text-slate-700 dark:text-slate-200">
                                            Las acciones cambian según el estado del usuario.
                                        </p>
                                    </div>

                                    <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-violet-100 text-violet-700 dark:bg-violet-500/15 dark:text-violet-300">
                                        👥
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            {{-- Tabla usuarios --}}
            <section class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-xs dark:border-slate-800 dark:bg-slate-900">
                <div class="border-b border-slate-200 p-5 dark:border-slate-800 sm:p-6">
                    <div class="flex flex-col gap-4 xl:flex-row xl:items-end xl:justify-between">
                        <div>
                            <p class="text-xs font-bold uppercase tracking-[0.22em] text-violet-600 dark:text-violet-400">
                                Usuarios
                            </p>
                            <h3 class="mt-1 text-xl font-black text-slate-900 dark:text-white">
                                Lista de usuarios
                            </h3>
                            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
                                Filtra por estado o busca por nombre para localizar usuarios rápidamente.
                            </p>
                        </div>

                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-[220px_minmax(260px,360px)]">
                            <label class="block">
                                <span class="mb-1 block text-xs font-bold uppercase tracking-[0.16em] text-slate-400">
                                    Estado
                                </span>
                                <select id="estadoSelect"
                                        class="h-11 w-full rounded-2xl border-slate-200 bg-white px-4 text-sm font-semibold text-slate-700 shadow-xs transition focus:border-violet-400 focus:ring-violet-400 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100">
                                    <option value="all" {{ $estadoActual === 'all' ? 'selected' : '' }}>Todos</option>
                                    <option value="Activo" {{ $estadoActual === 'Activo' ? 'selected' : '' }}>Activo</option>
                                    <option value="Inactivo" {{ $estadoActual === 'Inactivo' ? 'selected' : '' }}>Inactivo</option>
                                    <option value="Solicitado" {{ $estadoActual === 'Solicitado' ? 'selected' : '' }}>Solicitado</option>
                                </select>
                            </label>

                            <label class="block">
                                <span class="mb-1 block text-xs font-bold uppercase tracking-[0.16em] text-slate-400">
                                    Buscar usuario
                                </span>
                                <div class="relative">
                                    <input id="qInput"
                                           type="search"
                                           placeholder="Buscar por nombre"
                                           value="{{ $busquedaActual }}"
                                           class="h-11 w-full rounded-2xl border-slate-200 bg-white px-4 pr-11 text-sm font-semibold text-slate-700 shadow-xs transition placeholder:text-slate-400 focus:border-violet-400 focus:ring-violet-400 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100" />

                                    <div class="pointer-events-none absolute inset-y-0 right-4 flex items-center text-slate-400">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor">
                                            <path fill-rule="evenodd" d="M9 3.5a5.5 5.5 0 100 11 5.5 5.5 0 000-11zM2 9a7 7 0 1112.452 4.391l3.328 3.329a.75.75 0 11-1.415.707l-3.329-3.328A7 7 0 012 9z" clip-rule="evenodd" />
                                        </svg>
                                    </div>
                                </div>
                            </label>
                        </div>
                    </div>
                </div>

                <div class="p-5 sm:p-6">
                    <div id="usersTableWrap" class="overflow-hidden rounded-2xl border border-slate-200 dark:border-slate-800">
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-800">
                                <thead class="bg-slate-50 dark:bg-slate-950/60">
                                    <tr>
                                        <th class="px-4 py-3 text-center text-[11px] font-black uppercase tracking-[0.14em] text-slate-500 dark:text-slate-400">
                                            N°
                                        </th>
                                        <th class="px-4 py-3 text-left text-[11px] font-black uppercase tracking-[0.14em] text-slate-500 dark:text-slate-400">
                                            Nombre
                                        </th>
                                        <th class="px-4 py-3 text-left text-[11px] font-black uppercase tracking-[0.14em] text-slate-500 dark:text-slate-400">
                                            Correo
                                        </th>
                                        <th class="px-4 py-3 text-center text-[11px] font-black uppercase tracking-[0.14em] text-slate-500 dark:text-slate-400">
                                            Estado
                                        </th>
                                        <th class="px-4 py-3 text-center text-[11px] font-black uppercase tracking-[0.14em] text-slate-500 dark:text-slate-400">
                                            Acciones
                                        </th>
                                    </tr>
                                </thead>

                                <tbody id="tableBody" class="divide-y divide-slate-200 bg-white dark:divide-slate-800 dark:bg-slate-900">
                                    @include('Dashboard.GestionUsuariosView.partials.tbody', ['items' => $items])
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div id="tablePagination" class="mt-5">
                        @include('Dashboard.GestionUsuariosView.partials.pagination', ['items' => $items])
                    </div>
                </div>
            </section>
        </div>
    </div>
</x-app-layout>
