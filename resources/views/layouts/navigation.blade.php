<nav x-data="{ open: false }"
     class="bg-white/80 dark:bg-gray-800/80 backdrop-blur-sm border-b border-gray-200 dark:border-gray-700 transition-colors duration-200 relative z-50">

    <!-- Primary Navigation Menu -->
    <div class="max-w-[1600px] mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex justify-between h-16 items-center">
            <div class="flex min-w-0 items-center gap-3">
                @php
                    $user = auth()->user();

                    $homeRoute = $user
                        ? route('scada.index')
                        : route('landing');

                    $isScad = request()->routeIs('scada.index');
                    $isDash = request()->routeIs('dashboard');
                    $isComp = request()->routeIs('comparacion');
                    $isHort = request()->routeIs('hortalizas');
                    $isHist = request()->routeIs('history') || request()->routeIs('history.*');
                    $isGest = request()->routeIs('gestion.index');

                    $isAdmin = $user?->isAdmin() ?? false;
                @endphp
                <!-- Logo -->
                <a href="{{ $homeRoute }}" class="shrink-0">
                    <img src="{{ asset('images/logo.png') }}" alt="Logo" class="h-10 w-10 rounded-xl shadow-xs">
                </a>

                <!-- Tabs (Desktop) -->
                @auth
                <div class="hidden xl:flex items-center">
                    <div class="primary-tabs flex items-center gap-1 bg-gray-100/70 dark:bg-gray-900/50 border border-gray-200 dark:border-gray-700 rounded-xl p-1">
                        <a href="{{ route('scada.index') }}"
                        class="inline-flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-medium transition
                                {{ $isScad
                                    ? 'bg-white text-slate-700 shadow-xs dark:bg-gray-700 dark:text-slate-200'
                                    : 'text-gray-600 hover:text-gray-800 dark:text-gray-300 dark:hover:text-white' }}">
                            <svg class="h-5 w-5 {{ $isScad ? 'text-slate-600 dark:text-slate-300' : 'text-gray-400 dark:text-gray-400' }}"
                                viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M4 5h11a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2z"/>
                                <path d="M6.5 10h5.5"/>
                                <path d="M6.5 13h4"/>
                                <path d="M6.5 16h3"/>
                                <circle cx="18.5" cy="9" r="2"/>
                                <path d="M16 14h1.5a2 2 0 0 0 2-2v-1"/>
                            </svg>
                            <span>Scada</span>
                        </a>

                        <a href="{{ route('dashboard') }}"
                           class="inline-flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-medium transition {{ $isDash ? 'bg-white text-indigo-700 shadow-xs dark:bg-gray-700 dark:text-indigo-200' : 'text-gray-600 hover:text-gray-800 dark:text-gray-300 dark:hover:text-white' }}">
                            <svg class="h-5 w-5 {{ $isDash ? 'text-indigo-600 dark:text-indigo-300' : 'text-gray-400' }}"
                                 fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-width="2" d="M3 12l9-9 9 9M4 10v10h6V14h4v6h6V10"/>
                            </svg>
                            <span>Resumen</span>
                        </a>

                        <!-- Comparación -->
                        <a href="{{ route('comparacion') }}"
                           class="inline-flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-medium transition
                                {{ $isComp
                                    ? 'bg-white text-purple-700 shadow-xs dark:bg-gray-700 dark:text-purple-200'
                                    : 'text-gray-700 hover:text-gray-900 dark:text-gray-300 dark:hover:text-white' }}">
                            <svg class="h-5 w-5 {{ $isComp ? 'text-purple-600 dark:text-purple-300' : 'text-gray-400 dark:text-gray-400' }}" 
                                viewBox="0 0 24 24" fill="none" stroke="currentColor" 
                                stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M3 20h18"/>
                                <path d="M5 20V12h3v8z"/>
                                <path d="M16 20V8h3v12z"/>
                                <path d="M8 4h8"/>
                                <path d="M10 2l-2 2 2 2"/>
                                <path d="M14 2l2 2-2 2"/>
                            </svg>
                            <span>Comparación</span>
                        </a>
                        
                        <!-- HORTALIZAS -->
                        <a href="{{ route('hortalizas') }}"
                           class="inline-flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-medium transition
                                {{ $isHort
                                    ? 'bg-white text-green-700 shadow-xs dark:bg-gray-700 dark:text-green-200'
                                    : 'text-gray-700 hover:text-gray-900 dark:text-gray-300 dark:hover:text-white' }}">
                            <svg class="h-5 w-5 {{ $isHort ? 'text-green-600 dark:text-green-300' : 'text-gray-400 dark:text-gray-400' }}" 
                                viewBox="0 0 24 24" fill="none" stroke="currentColor" 
                                stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M12 20v-7"/>
                                <path d="M12 13C12 7 6 5 6 5s-1 6 6 8"/>
                                <path d="M12 13c0-6 6-8 6-8s1 6-6 8"/>
                                <path d="M3 20h18"/>
                            </svg>
                            <span>Hortalizas</span>
                        </a>

                        <!-- HISTORIAL -->
                        <a href="{{ route('history') }}"
                           class="inline-flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-medium transition
                                  {{ $isHist
                                      ? 'bg-white text-pink-700 shadow-xs dark:bg-gray-700 dark:text-pink-200'
                                      : 'text-gray-600 hover:text-gray-800 dark:text-gray-300 dark:hover:text-white' }}">
                            <svg class="h-5 w-5 {{ $isHist ? 'text-pink-600 dark:text-pink-300' : 'text-gray-400 dark:text-gray-400' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                <path stroke-width="2" d="M12 8v5l3 3M12 22a10 10 0 110-20 10 10 0 010 20z"/>
                            </svg>
                            <span>Historial</span>
                        </a>

                        @can('view-smart-rules')
                            <x-definition-nav-link kind="calendar" />
                            <x-definition-nav-link kind="smart" />
                        @endcan

                        <!-- GESTIÓN DE USUARIOS -->
                        @if($isAdmin)
                            <a href="{{ route('gestion.index') }}"
                            class="inline-flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-medium transition
                                    {{ $isGest
                                        ? 'bg-white text-amber-700 shadow-xs dark:bg-gray-700 dark:text-amber-200'
                                        : 'text-gray-600 hover:text-gray-800 dark:text-gray-300 dark:hover:text-white' }}">
                                <svg class="h-5 w-5 {{ $isGest ? 'text-amber-600 dark:text-amber-300' : 'text-gray-400 dark:text-gray-400' }}" 
                                    viewBox="0 0 24 24" fill="none" stroke="currentColor" 
                                    stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <circle cx="9" cy="7" r="3"/>
                                    <path d="M4 20v-2a5 5 0 0 1 5-5h0"/>
                                    <circle cx="18" cy="13" r="2"/>
                                    <path d="M18 9v2M18 15v2M14 13h2M20 13h2M16.6 10.6l1.4 1.4M16.6 15.4l1.4-1.4M19.4 12l1.4-1.4M19.4 14l1.4 1.4"/>
                                </svg>
                                <span>Usuarios</span>
                            </a>
                        @endif
                    </div> <!-- Cierre de tabs -->
                </div> <!-- Cierre sm:flex -->
                @endauth
            </div>

            

            <!-- Right side (Desktop) -->
            <div class="hidden shrink-0 xl:flex xl:items-center xl:space-x-3 relative">
                @auth
                <!-- 🔔 Botón de notificaciones -->
                <div class="relative" id="noti-container">
                    <button id="btn-notificaciones"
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
            <div class="-me-2 flex shrink-0 items-center gap-2 xl:hidden">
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
    </div>

    <!-- Menú móvil -->
    <div id="responsive-navigation" :class="{ 'block': open, 'hidden': !open }" class="hidden xl:hidden bg-white dark:bg-gray-800 border-t border-gray-200 dark:border-gray-700">
        <div class="pt-2 pb-3 space-y-1">
            <a href="{{ route('scada.index') }}"
            class="block pl-3 pr-4 py-2 border-l-4 text-base font-medium 
            {{ request()->routeIs('scada.index') ? 'bg-slate-50 border-slate-500 text-slate-700 dark:bg-gray-700 dark:text-slate-200' : 'border-transparent text-gray-600 hover:bg-gray-50 hover:border-gray-300 dark:text-gray-300 dark:hover:bg-gray-700' }}">
                Interfaz Scada
            </a>
            <a href="{{ route('dashboard') }}"
               class="block pl-3 pr-4 py-2 border-l-4 text-base font-medium 
               {{ request()->routeIs('dashboard') ? 'bg-indigo-50 border-indigo-500 text-indigo-700 dark:bg-gray-700 dark:text-indigo-200' : 'border-transparent text-gray-600 hover:bg-gray-50 hover:border-gray-300 dark:text-gray-300 dark:hover:bg-gray-700' }}">
                Resumen
            </a>
            <a href="{{ route('comparacion') }}"
               class="block pl-3 pr-4 py-2 border-l-4 text-base font-medium 
               {{ request()->routeIs('comparacion') ? 'bg-purple-50 border-purple-500 text-purple-700 dark:bg-gray-700 dark:text-purple-200' : 'border-transparent text-gray-600 hover:bg-gray-50 hover:border-gray-300 dark:text-gray-300 dark:hover:bg-gray-700' }}">
                Comparación
            </a>
            <a href="{{ route('hortalizas') }}"
                class="block pl-3 pr-4 py-2 border-l-4 text-base font-medium 
                {{ request()->routeIs('hortalizas') ? 'bg-green-50 border-green-500 text-green-700 dark:bg-gray-700 dark:text-green-200' : 'border-transparent text-gray-600 hover:bg-gray-50 hover:border-gray-300 dark:text-gray-300 dark:hover:bg-gray-700' }}">
                    Hortalizas
            </a>
            <a href="{{ route('history') }}"
               class="block pl-3 pr-4 py-2 border-l-4 text-base font-medium 
               {{ request()->routeIs('history') ? 'bg-pink-50 border-pink-500 text-pink-700 dark:bg-gray-700 dark:text-pink-200' : 'border-transparent text-gray-600 hover:bg-gray-50 hover:border-gray-300 dark:text-gray-300 dark:hover:bg-gray-700' }}">
                Historial
            </a>
            @can('view-smart-rules')
                <x-definition-nav-link kind="calendar" :mobile="true" />
                <x-definition-nav-link kind="smart" :mobile="true" />
            @endcan
            @if($isAdmin)
                <a href="{{ route('gestion.index') }}"
                class="block pl-3 pr-4 py-2 border-l-4 text-base font-medium 
                {{ request()->routeIs('gestion.index') ? 'bg-amber-50 border-amber-500 text-amber-700 dark:bg-gray-700 dark:text-amber-200' : 'border-transparent text-gray-600 hover:bg-gray-50 hover:border-gray-300 dark:text-gray-300 dark:hover:bg-gray-700' }}">
                    Gestión Usuarios
                </a>
            @endif
        </div>

        <!-- Menú usuario en móvil -->
        @auth
        <div class="pt-4 pb-1 border-t border-gray-200 dark:border-gray-700">
            <div class="px-4">
                <div class="font-medium text-base text-gray-800 dark:text-gray-200">{{ Auth::user()->name }}</div>
                <div class="font-medium text-sm text-gray-500">{{ Auth::user()->email }}</div>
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
