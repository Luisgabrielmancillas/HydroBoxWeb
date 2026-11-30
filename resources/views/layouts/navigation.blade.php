<nav aria-label="Navegación principal" x-data="{ open: false }"
     class="bg-white/80 dark:bg-gray-800/80 backdrop-blur-sm border-b border-gray-200 dark:border-gray-700 transition-colors duration-200 relative z-50">

    @php
        $user = auth()->user();
        $homeRoute = $user ? route('scada.index') : route('landing');
        $items = [
            ['route' => 'scada.index', 'tone' => 'slate', 'icon' => 'ri-dashboard-3-line', 'label' => 'SCADA'],
            ['route' => 'dashboard', 'tone' => 'cyan', 'icon' => 'ri-home-4-line', 'label' => 'Resumen'],
            ['route' => 'comparacion', 'tone' => 'indigo', 'icon' => 'ri-bar-chart-2-line', 'label' => 'Comparación'],
            ['route' => 'hortalizas', 'tone' => 'emerald', 'icon' => 'ri-plant-line', 'label' => 'Hortalizas'],
            ['route' => 'history', 'match' => 'history*', 'tone' => 'sky', 'icon' => 'ri-history-line', 'label' => 'Historial'],
        ];
        if ($user?->can('view-smart-rules')) {
            $items[] = ['route' => 'scada.automations.index', 'match' => '*scada.automations.*', 'tone' => 'teal', 'icon' => 'ri-calendar-2-line', 'label' => 'Automatizaciones'];
            $items[] = ['route' => 'scada.smart-rules', 'match' => '*scada.smart-rules*', 'tone' => 'orange', 'icon' => 'ri-flow-chart', 'label' => 'Reglas inteligentes'];
        }
        if ($user?->isAdmin()) {
            $items[] = ['route' => 'gestion.index', 'match' => 'gestion.*', 'tone' => 'violet', 'icon' => 'ri-team-line', 'label' => 'Usuarios'];
        }
    @endphp

    <div class="mx-auto flex min-h-16 max-w-[1600px] items-center justify-between gap-2 px-4 sm:px-6 xl:justify-start">
        <a href="{{ $homeRoute }}" class="shrink-0" aria-label="Inicio de HydroBox">
            <img src="{{ asset('images/logo.png') }}" alt="" class="h-10 w-10 rounded-xl shadow-xs">
        </a>

        @auth
            <div class="workspace-nav-tabs hidden min-w-0 flex-wrap items-center gap-1 rounded-xl border border-gray-200 bg-gray-100/70 p-1 dark:border-gray-700 dark:bg-gray-900/50 xl:flex">
                @foreach ($items as $item)
                    <x-workspace-nav-link :item="$item" />
                @endforeach
            </div>
        @endauth

        <!-- Acciones de escritorio -->
        <div class="relative hidden shrink-0 items-center gap-2 xl:flex">
            @auth
            <!-- Notificaciones -->
            <div class="relative" id="noti-container">
                <button id="btn-notificaciones" type="button" aria-label="Notificaciones"
                        class="relative flex items-center gap-2 px-3 py-1.5 rounded-lg border border-gray-300 dark:border-gray-700
                               text-gray-700 dark:text-gray-200 hover:bg-gray-100 dark:hover:bg-gray-700 transition">
                    <i class="ri-notification-3-line text-lg"></i>
                    <span id="noti-count"
                          class="hidden absolute -top-1 -right-1 bg-red-600 text-white text-xs rounded-full w-4 h-4 flex items-center justify-center">0</span>
                </button>

                <!-- Menú desplegable de notificaciones -->
                <div id="noti-menu"
                     class="hidden absolute right-0 mt-2 w-80 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg shadow-lg p-2 z-50">
                    <p class="text-sm text-gray-500 dark:text-gray-400 text-center py-2">No hay notificaciones</p>
                </div>
            </div>


            <x-theme-toggle />
            <x-dropdown align="right" width="48">
                <x-slot name="trigger">
                    <button type="button" aria-haspopup="true" :aria-expanded="open.toString()"
                        class="inline-flex items-center px-3 py-2 border border-transparent text-sm leading-4 font-medium rounded-md text-gray-600 dark:text-gray-300 bg-white/60 dark:bg-gray-800/60 hover:text-gray-900 dark:hover:text-white focus:outline-hidden transition">
                        <div class="max-w-24 truncate 2xl:max-w-40">{{ Auth::user()->name }}</div>
                        <div class="ms-1">
                            <svg class="fill-current h-4 w-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20">
                                <path fill-rule="evenodd"
                                      d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z"
                                      clip-rule="evenodd"/>
                            </svg>
                        </div>
                    </button>
                </x-slot>
                <x-slot name="content">
                    <x-dropdown-link :href="route('profile.edit')">Perfil</x-dropdown-link>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit"
                                class="block w-full px-4 py-2 text-start text-sm leading-5 text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800 focus:outline-hidden focus:bg-gray-100 dark:focus:bg-gray-800 transition duration-150 ease-in-out">
                            Cerrar sesión
                        </button>
                    </form>
                </x-slot>
            </x-dropdown>
            @endauth
        </div>

        <!-- Botón menú móvil -->
        <div class="flex shrink-0 items-center gap-2 xl:hidden">
            <x-theme-toggle />
            <button type="button" @click="open = !open" aria-label="Abrir menú de navegación"
                    :aria-expanded="open.toString()" aria-controls="responsive-navigation"
                    class="inline-flex items-center justify-center p-2 rounded-md text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-200 hover:bg-gray-100 dark:hover:bg-gray-700 focus:outline-hidden transition">
                <svg class="h-6 w-6" stroke="currentColor" fill="none" viewBox="0 0 24 24">
                    <path :class="{ 'hidden': open, 'inline-flex': !open }"
                          class="inline-flex" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                          d="M4 6h16M4 12h16M4 18h16"/>
                    <path :class="{ 'hidden': !open, 'inline-flex': open }"
                          class="hidden" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                          d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>
    </div>

    <!-- Menú móvil -->
    <div id="responsive-navigation" :class="{ 'block': open, 'hidden': !open }" class="hidden overflow-y-auto overscroll-contain xl:hidden bg-white dark:bg-gray-800 border-t border-gray-200 dark:border-gray-700">
        @auth
            <div class="space-y-1 pb-3 pt-2">
                @foreach ($items as $item)
                    <x-workspace-nav-link :item="$item" :mobile="true" />
                @endforeach
            </div>
        @endauth

        <!-- Menú usuario en móvil -->
        @auth
        <div class="pt-4 pb-1 border-t border-gray-200 dark:border-gray-700">
            <div class="px-4">
                <div class="font-medium text-base text-gray-800 dark:text-gray-200">{{ Auth::user()->name }}</div>
                <div class="break-all text-sm font-medium text-gray-500 dark:text-gray-400">{{ Auth::user()->email }}</div>
            </div>

            <div class="mt-3 space-y-1">
                <x-responsive-nav-link :href="route('profile.edit')">Perfil</x-responsive-nav-link>

                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit"
                            class="block w-full pl-3 pr-4 py-2 border-l-4 border-transparent text-start text-base font-medium text-gray-600 dark:text-gray-400 hover:text-gray-800 dark:hover:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 focus:outline-hidden transition duration-150 ease-in-out">
                        Cerrar sesión
                    </button>
                </form>
            </div>
        </div>
        @endauth

    </div>
</nav>
