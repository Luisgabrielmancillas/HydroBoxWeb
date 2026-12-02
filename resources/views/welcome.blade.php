<!doctype html>
<html lang="es" class="scroll-smooth">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>HydroBox</title>
  <meta name="description" content="HydroBox: proyecto de monitoreo y automatización hidropónica con sensores, Jetson, servidor propio e interfaces Web, Mobile y Desktop.">

  {{-- Anti-FOUC: fija el tema antes de pintar --}}
  <script>
  (function () {
    try {
      const t = localStorage.getItem('theme');
      const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
      if (t === 'dark' || (!t && prefersDark)) {
        document.documentElement.classList.add('dark');
      } else {
        document.documentElement.classList.remove('dark');
      }
    } catch (e) {}
  })();
  </script>

  {{-- Vite --}}
  @vite(['resources/css/app.css','resources/js/app.js'])

  {{-- Iconos --}}
  <link href="https://cdn.jsdelivr.net/npm/remixicon@3.5.0/fonts/remixicon.css" rel="stylesheet"/>
  <!-- Favicons PNG -->
  <link rel="icon" href="{{ asset('favicon-32.png') }}" sizes="32x32" type="image/png">
  <link rel="icon" href="{{ asset('favicon-16.png') }}" sizes="16x16" type="image/png">

  <!-- iOS -->
  <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}" sizes="180x180">

  <!-- (Opcional) Compatibilidad extra -->
  <link rel="shortcut icon" href="{{ asset('favicon.ico') }}" type="image/x-icon">
  <style>
    /* Glow del hero + evitar overflow horizontal */
    .halo{position:relative; overflow:hidden;}
    .halo::before{
      content:"";
      position:absolute; inset:-10% -10% auto -10%;
      height:380px; filter: blur(80px);
      background: radial-gradient(60% 60% at 50% 40%,
        rgba(16,185,129,.25), rgba(99,102,241,.18) 45%, transparent 70%);
      pointer-events:none;
    }
  </style>
</head>
<body class="antialiased selection:bg-emerald-400/30 selection:text-emerald-100 overflow-x-hidden
             bg-white text-slate-900
             dark:bg-slate-950 dark:text-slate-100">

  <!-- Navbar -->
  <header class="sticky top-0 z-40 backdrop-blur-sm supports-[backdrop-filter]:bg-white/70 dark:supports-[backdrop-filter]:bg-slate-950/60 border-b border-slate-200 dark:border-white/5 transition">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 py-3 flex items-center justify-between">
      <a href="/" class="flex items-center gap-3">
        <img src="{{ asset('images/logo.png') }}" alt="Logo" class="h-10 w-10 rounded-xl shadow-xs">
        <span class="text-sm sm:text-base font-semibold tracking-wide">HydroBox<span class="hidden 2xl:inline"> | Sistema Hidropónico</span></span>
      </a>

      <nav aria-label="Secciones" class="hidden xl:flex items-center gap-4 text-sm text-slate-600 dark:text-slate-300">
        <a href="#funciona" data-scroll="#funciona" class="hover:text-slate-900 dark:hover:text-white">¿Cómo funciona?</a>
        <a href="#arquitectura" data-scroll="#arquitectura" class="hover:text-slate-900 dark:hover:text-white">Arquitectura</a>
        <a href="#servidor" data-scroll="#servidor" class="hover:text-slate-900 dark:hover:text-white">Servidor</a>
        <a href="#rutinas" data-scroll="#rutinas" class="hover:text-slate-900 dark:hover:text-white">Rutinas</a>
        <a href="#monitoreo" data-scroll="#monitoreo" class="hover:text-slate-900 dark:hover:text-white">Rangos</a>
        <a href="#guia" data-scroll="#guia" class="hover:text-slate-900 dark:hover:text-white">Guía de cultivo</a>
      </nav>

      <div class="flex items-center gap-2">
        <a href="{{ route('login') }}" class="inline-flex items-center gap-2 rounded-xl border border-slate-200 dark:border-white/10 px-3 py-1.5 text-xs font-medium hover:bg-slate-50 dark:hover:bg-white/5 transition">
          <i class="ri-login-circle-line text-base opacity-90"></i> <span>Ingresar</span>
        </a>
        <a href="{{ route('register') }}" class="hidden sm:inline-flex items-center gap-2 rounded-xl bg-gradient-to-tr from-emerald-400 to-sky-600 px-3 py-1.5 text-xs font-semibold shadow-lg shadow-emerald-900/20 hover:brightness-110 transition text-slate-900">
          <i class="ri-user-add-line text-base"></i> <span>Registrarse</span>
        </a>
        <x-theme-toggle />
      </div>
    </div>
  </header>
  {{-- Flash messages con autocierre --}}
  @if (session('error') || session('status'))
    <div x-data="{ show: true }"
        x-init="setTimeout(() => show = false, 5000)"
        x-show="show"
        x-transition.opacity.duration.300ms
        class="border-b border-gray-200 dark:border-white/5 bg-white/70 dark:bg-gray-900/60 backdrop-blur-sm">
      <div class="max-w-7xl mx-auto px-4 sm:px-6 py-3">
        @if (session('error'))
          <div class="relative rounded-lg px-4 py-2 text-sm font-medium
                      bg-rose-50 text-rose-700 ring-1 ring-rose-200
                      dark:bg-rose-900/20 dark:text-rose-200 dark:ring-rose-800">
            {{ session('error') }}
            <button type="button" @click="show=false"
                    class="absolute right-2 top-1/2 -translate-y-1/2 text-rose-500 hover:text-rose-700">
              &times;
            </button>
          </div>
        @endif

        @if (session('status'))
          <div class="relative mt-2 rounded-lg px-4 py-2 text-sm font-medium
                      bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200
                      dark:bg-emerald-900/20 dark:text-emerald-200 dark:ring-emerald-800">
            {{ session('status') }}
            <button type="button" @click="show=false"
                    class="absolute right-2 top-1/2 -translate-y-1/2 text-emerald-600 hover:text-emerald-800">
              &times;
            </button>
          </div>
        @endif
      </div>
    </div>
  @endif

  <!-- Hero -->
  <section id="home" class="halo">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 pt-14 pb-12">
      <div class="grid lg:grid-cols-2 items-center gap-10">
        <div class="space-y-6">
          <h1 class="text-4xl sm:text-5xl font-black leading-tight sm:leading-none">
            Hidroponía con <span class="bg-gradient-to-tr from-emerald-400 to-sky-400 bg-clip-text text-transparent">HydroBox</span>, monitoreo y control en un mismo sistema.
          </h1>
          <p class="muted leading-relaxed">
            Sensores de ambiente y agua, actuadores y cámara conectados a una <b>Jetson</b>, con interfaces <b>Web, Mobile y Desktop</b>. Un proyecto de tesis que integra supervisión del cultivo, historial y automatización mediante una plataforma común.
          </p>
          <p class="text-sm font-medium text-emerald-700 dark:text-emerald-300">Proyecto en integración y validación para piloto.</p>
          <div class="flex flex-wrap items-center gap-3">
            <a href="#funciona" class="rounded-xl bg-slate-50 px-4 py-2 text-sm ring-1 ring-slate-200 hover:bg-slate-100 transition dark:bg-white/10 dark:ring-white/15 dark:hover:bg-white/15">¿Cómo funciona?</a>
            <a href="#arquitectura" class="rounded-xl bg-gradient-to-tr from-emerald-400 to-sky-600 px-4 py-2 text-sm font-semibold shadow-lg shadow-emerald-900/20 hover:brightness-110 transition text-slate-900">Ver arquitectura</a>
          </div>
        </div>

        <!-- Mockup de sistema -->
        <div class="relative">
          <div class="rounded-2xl card-soft shadow-2xl">
            <div class="rounded-xl card-soft">
              <div class="grid sm:grid-cols-2 gap-4">
                <div class="card">
                  <p class="kicker">Depósito</p>
                  <p class="mt-1 font-semibold">Solución recirculante</p>
                </div>
                <div class="card">
                  <p class="kicker">Luz</p>
                  <p class="mt-1 font-semibold">Periodo de tiempo automatizado</p>
                </div>
              </div>

              <div class="mt-5 card">
                <p class="kicker">Nutrientes</p>
                <p class="mt-1 font-semibold">FloraMicro | FloraGrow | FloraBloom</p>
                <div class="mt-3 muted text-sm">Dosificación configurable, sujeta a calibración y límites de seguridad</div>
              </div>

              <div class="mt-5 card">
                <p class="text-sm muted">Sensores: Humedad - Temperatura ambiente - pH - ORP - Temperatura del agua - Nivel ultrasónico.</p>
              </div>
            </div>
          </div>
        </div> <!-- /Mockup -->
      </div>
    </div>
  </section>

  <!-- Cómo funciona -->
  <section id="funciona" class="landing-section landing-section-muted py-14 scroll-mt-24">
    <div class="max-w-7xl mx-auto px-4 sm:px-6">
      <div class="mb-8">
        <h2 class="text-3xl font-bold">¿Cómo funciona el sistema?</h2>
        <p class="muted mt-2">Del invernadero a las aplicaciones: medición, procesamiento local y consulta de la información.</p>
      </div>
      <div class="grid lg:grid-cols-4 gap-6">
        <article class="card">
          <div class="h-10 w-10 grid place-items-center rounded-lg bg-gradient-to-tr from-emerald-400 to-sky-400 text-slate-900 font-bold">1</div>
          <h3 class="mt-4 font-semibold">Sensores</h3>
          <p class="mt-2 text-sm muted">Registran pH, ORP, temperatura y nivel del agua, además de temperatura y humedad ambiental.</p>
        </article>

        <article class="card">
          <div class="h-10 w-10 grid place-items-center rounded-lg bg-gradient-to-tr from-emerald-400 to-sky-400 text-slate-900 font-bold">2</div>
          <h3 class="mt-4 font-semibold">Procesamiento local</h3>
          <p class="mt-2 text-sm muted">La Jetson es el nodo de campo para integrar sensores, actuadores y cámara.</p>
        </article>

        <article class="card">
          <div class="h-10 w-10 grid place-items-center rounded-lg bg-gradient-to-tr from-emerald-400 to-sky-400 text-slate-900 font-bold">3</div>
          <h3 class="mt-4 font-semibold">Servidor central</h3>
          <p class="mt-2 text-sm muted">Infraestructura propia preparada para alojar la API, la base de datos y los servicios de comunicación.</p>
        </article>

        <article class="card">
          <div class="h-10 w-10 grid place-items-center rounded-lg bg-gradient-to-tr from-emerald-400 to-sky-400 text-slate-900 font-bold">4</div>
          <h3 class="mt-4 font-semibold">Tres interfaces</h3>
          <p class="mt-2 text-sm muted">Web, Mobile y Desktop permiten consultar el cultivo y sus registros según los permisos de cada cuenta.</p>
        </article>
      </div>
    </div>
  </section>

  <!-- Arquitectura -->
  <section id="arquitectura" class="landing-section py-14 scroll-mt-24">
    <div class="max-w-7xl mx-auto px-4 sm:px-6">
      <div class="grid lg:grid-cols-2 gap-8 items-stretch">
        <!-- Izquierda -->
        <div class="flex flex-col gap-6">
          <div class="mb-2">
            <h2 class="text-3xl font-bold">Arquitectura de HydroBox</h2>
            <p class="muted mt-2">Actuadores y sensores integrados para automatizar la estabilidad del cultivo.</p>
          </div>

          <!-- Actuadores -->
          <div class="card">
            <h3 class="font-semibold flex items-center gap-2">
              <i class="ri-toggle-line text-emerald-500 dark:text-emerald-300"></i> Actuadores
            </h3>
            <ul class="mt-4 space-y-3 text-sm muted">
              <li class="flex items-start gap-3"><i class="ri-water-flash-line text-emerald-500 dark:text-emerald-300 text-lg"></i>
                <span><b>Bomba de agua:</b> impulsa la solución desde el depósito hacia las plantas (recirculación).</span>
              </li>
              <li class="flex items-start gap-3"><i class="ri-windy-line text-emerald-500 dark:text-emerald-300 text-lg"></i>
                <span><b>Ventilador:</b> permite renovar y hacer circular el aire del invernadero.</span>
              </li>
              <li class="flex items-start gap-3"><i class="ri-sun-line text-indigo-500 dark:text-indigo-300 text-lg"></i>
                <span><b>Lámpara:</b> iluminación con horarios configurables para el cultivo.</span>
              </li>
              <li class="flex items-start gap-3"><i class="ri-contrast-drop-2-line text-sky-500 dark:text-sky-300 text-lg"></i>
                <span><b>Bombas dosificadoras (x3):</b> FloraMicro, FloraGrow y FloraBloom, con volúmenes definidos y calibración previa.</span>
              </li>
            </ul>
          </div>

          <!-- Sensores -->
          <div class="card">
            <h3 class="font-semibold flex items-center gap-2">
              <i class="ri-radar-line text-sky-500 dark:text-sky-300"></i> Sensores
            </h3>
            <ul class="mt-4 grid sm:grid-cols-2 gap-3 text-sm">
              <li class="rounded-lg p-3 ring-1 bg-white ring-slate-200 dark:bg-slate-800/40 dark:ring-white/10"><b>Humedad ambiente</b></li>
              <li class="rounded-lg p-3 ring-1 bg-white ring-slate-200 dark:bg-slate-800/40 dark:ring-white/10"><b>Temperatura ambiente</b></li>
              <li class="rounded-lg p-3 ring-1 bg-white ring-slate-200 dark:bg-slate-800/40 dark:ring-white/10"><b>pH del agua</b></li>
              <li class="rounded-lg p-3 ring-1 bg-white ring-slate-200 dark:bg-slate-800/40 dark:ring-white/10"><b>ORP del agua</b></li>
              <li class="rounded-lg p-3 ring-1 bg-white ring-slate-200 dark:bg-slate-800/40 dark:ring-white/10"><b>Temperatura del agua</b></li>
              <li class="rounded-lg p-3 ring-1 bg-white ring-slate-200 dark:bg-slate-800/40 dark:ring-white/10"><b>Nivel ultrasónico</b></li>
            </ul>
          </div>
        </div>

        <!-- Derecha -->
        <div class="min-w-0 w-full self-center">
          <figure class="overflow-hidden rounded-2xl border border-slate-200 bg-slate-950 shadow-2xl dark:border-white/10">
            <video id="greenhouse-video" class="aspect-video w-full object-contain" width="1280" height="720"
                   autoplay muted loop playsinline controls preload="metadata" aria-label="Visualización del invernadero HydroBox" aria-describedby="greenhouse-caption">
              <source src="{{ asset('videos/Invernadero.mp4') }}" type="video/mp4">
              Tu navegador no reproduce este video. <a href="{{ asset('videos/Invernadero.mp4') }}">Abrir video del invernadero</a>.
            </video>
          </figure>
          <p id="greenhouse-caption" class="mt-3 text-sm muted">Visualización del invernadero y su estructura. Puedes pausar la reproducción desde los controles.</p>
          <div class="card mt-6">
            <h3 class="font-semibold">Nodo local: NVIDIA Jetson Orin Nano</h3>
            <p class="mt-2 text-sm muted">Concentra las conexiones del equipo y el procesamiento de imágenes. La operación local y la comunicación con el servidor se están integrando y validando para el piloto.</p>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- Servidor -->
  <section id="servidor" class="landing-section landing-section-muted py-14 scroll-mt-24">
    <div class="max-w-7xl mx-auto px-4 sm:px-6">
      <div class="grid lg:grid-cols-2 gap-8 items-center">
        <div class="min-w-0">
          <p class="text-sm font-semibold uppercase tracking-widest text-sky-700 dark:text-sky-300">Infraestructura propia</p>
          <h2 class="mt-2 text-3xl font-bold">El servidor de HydroBox</h2>
          <p class="mt-3 muted">Un equipo recuperado y acondicionado para centralizar la información del proyecto y preparar el acceso a las aplicaciones.</p>
          <div class="mt-6 grid sm:grid-cols-2 gap-4">
            <article class="card">
              <h3 class="font-semibold">Dell Vostro 470</h3>
              <ul class="mt-3 space-y-2 text-sm muted">
                <li>Intel Core i7-3770</li>
                <li>16 GB de memoria RAM</li>
                <li>SSD SATA de 480 GB</li>
              </ul>
            </article>
            <article class="card">
              <h3 class="font-semibold">Proxmox + Debian 13</h3>
              <ul class="mt-3 space-y-2 text-sm muted">
                <li>Máquina virtual exclusiva para HydroBox</li>
                <li>4 vCPU y 6 GB de RAM</li>
                <li>120 GB de disco virtual</li>
              </ul>
            </article>
          </div>
          <div class="card mt-4">
            <h3 class="font-semibold">Servicios previstos</h3>
            <p class="mt-2 text-sm muted">Aplicación Web y API, MariaDB, mensajería MQTT y servicios de video, con la Jetson como nodo local del invernadero.</p>
            <p class="mt-3 text-sm text-sky-700 dark:text-sky-300">La infraestructura base ya está preparada. El despliegue de los servicios y su integración con el equipo de campo son parte de la siguiente etapa.</p>
          </div>
        </div>
        <div class="min-w-0 w-full">
          <figure class="overflow-hidden rounded-2xl border border-slate-200 bg-slate-950 shadow-2xl dark:border-white/10">
            <video id="server-video" class="aspect-video w-full object-contain" width="1280" height="720"
                   autoplay muted loop playsinline controls preload="metadata" aria-label="Visualización del servidor HydroBox" aria-describedby="server-caption">
              <source src="{{ asset('videos/Servidor.mp4') }}" type="video/mp4">
              Tu navegador no reproduce este video. <a href="{{ asset('videos/Servidor.mp4') }}">Abrir video del servidor</a>.
            </video>
          </figure>
          <p id="server-caption" class="mt-3 text-sm muted">Visualización del servidor del proyecto. Puedes pausar la reproducción desde los controles.</p>
        </div>
      </div>
    </div>
  </section>

  <!-- Rutinas de operación -->
  <section id="rutinas" class="landing-section py-14 scroll-mt-24">
    <div class="max-w-7xl mx-auto px-4 sm:px-6">
      <div class="mb-8">
        <h2 class="text-3xl font-bold">Control y rutinas configurables</h2>
        <p class="muted mt-2">Programación, supervisión y revisión del cultivo durante la preparación del piloto.</p>
      </div>

      <div class="grid lg:grid-cols-3 gap-6">
        <div class="card">
          <h3 class="font-semibold flex items-center gap-2"><i class="ri-sun-foggy-line text-indigo-500 dark:text-indigo-300"></i> Programa de luz</h3>
          <p class="mt-2 text-sm muted">Horarios configurables de encendido y apagado, adaptados al cultivo y a la programación autorizada.</p>
          <div class="mt-4 text-xs text-slate-500 dark:text-slate-400">La operación física se valida durante la puesta en marcha.</div>
        </div>
        <div class="card">
          <h3 class="font-semibold flex items-center gap-2"><i class="ri-flask-line text-emerald-500 dark:text-emerald-300"></i> Dosificación de nutrientes</h3>
          <ul class="mt-2 space-y-2 text-sm muted">
            <li>• <b>FloraMicro</b></li>
            <li>• <b>FloraGrow</b></li>
            <li>• <b>FloraBloom</b></li>
          </ul>
          <div class="mt-3 text-xs text-slate-500 dark:text-slate-400">Volúmenes expresados en mililitros, sujetos a calibración y límites de seguridad.</div>
        </div>
        <div class="card bg-gradient-to-b from-emerald-100 to-transparent dark:from-emerald-400/10">
          <h3 class="font-semibold flex items-center gap-2"><i class="ri-water-flash-line text-emerald-500 dark:text-emerald-300"></i> Solución recirculante</h3>
          <p class="mt-2 text-sm muted">Supervisión del nivel, temperatura, pH y ORP del agua para apoyar la revisión del sistema hidropónico.</p>
        </div>
      </div>

      <!-- Checklist rápido -->
      <div class="mt-8 grid md:grid-cols-2 gap-6">
        <div class="card">
          <h4 class="font-semibold">Revisión diaria</h4>
          <ul class="mt-3 space-y-2 text-sm muted">
            <li>• Temperatura/humedad ambiente dentro de rango.</li>
            <li>• Flujo de recirculación continuo, sin obstrucciones.</li>
            <li>• Luz encendida en horario, ventilación funcionando.</li>
          </ul>
        </div>
        <div class="card">
          <h4 class="font-semibold">Revisión del plan de cultivo</h4>
          <ul class="mt-3 space-y-2 text-sm muted">
            <li>• Revisar nutrientes según el plan autorizado.</li>
            <li>• Comprobar pH y ORP registrados.</li>
            <li>• Verificar calibración y límites antes de dosificar.</li>
          </ul>
        </div>
      </div>
    </div>
  </section>

  <!-- Monitoreo -->
  <section id="monitoreo" class="landing-section landing-section-muted py-14 scroll-mt-24">
    <div class="max-w-7xl mx-auto px-4 sm:px-6">
      <div class="mb-4 text-center">
        <h2 class="text-3xl font-bold">Rangos de referencia del cultivo</h2>
        <p class="muted mt-2">Valores del catálogo de configuración para la hortaliza seleccionada; esta sección no muestra lecturas en vivo.</p>
      </div>

      {{-- Indicador de hortaliza seleccionada --}}
      <div class="flex justify-end mb-8">
        <span class="pill pill-emerald">
          Hortaliza seleccionada:
          @if(!empty($selectedCrop))
            <b>{{ $selectedCrop->nombre }}</b>
          @else
            <b>No hay</b>
          @endif
        </span>
      </div>

      {{-- Helpers locales para formatear (opcional) --}}
      @php
        $fmt = function($v) {
          // Quita ceros finales y punto sobrante (2 decimales como máximo)
          $s = number_format((float)$v, 2, '.', '');
          $s = rtrim(rtrim($s, '0'), '.');
          return $s;
        };
        $printRange = function($key) use ($ranges, $fmt) {
          if (isset($ranges[$key])) {
            $min = $fmt($ranges[$key]['min']);
            $max = $fmt($ranges[$key]['max']);
            $unit = $ranges[$key]['unit'] ?? '';
            return "{$min}–{$max}{$unit}";
          }
          return null; // sin datos
        };
      @endphp

      <!-- Fila 1 -->
      <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-6">
        {{-- Temperatura ambiente --}}
        <article class="card">
          <header class="flex items-center justify-between">
            <p class="kicker">Temperatura ambiente</p>
            <i class="ri-temp-hot-line text-2xl text-emerald-500 dark:text-emerald-300"></i>
          </header>
          <div class="mt-3">
            @if($val = $printRange('temp_ambiente'))
              <p class="text-2xl font-extrabold">{{ $val }}</p>
            @else
              <p class="text-2xl font-extrabold">— °C</p>
              <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Sin datos</p>
            @endif
          </div>
        </article>

        {{-- Humedad ambiente --}}
        <article class="card">
          <header class="flex items-center justify-between">
            <p class="kicker">Humedad ambiente</p>
            <i class="ri-water-percent-line text-2xl text-sky-500 dark:text-sky-300"></i>
          </header>
          <div class="mt-3">
            @if($val = $printRange('humedad'))
              <p class="text-2xl font-extrabold">{{ $val }}</p>
            @else
              <p class="text-2xl font-extrabold">— %</p>
              <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Sin datos</p>
            @endif
          </div>
        </article>

        {{-- pH del agua --}}
        <article class="card">
          <header class="flex items-center justify-between">
            <p class="kicker">pH del agua</p>
            <i class="ri-test-tube-line text-2xl text-indigo-500 dark:text-indigo-300"></i>
          </header>
          <div class="mt-3">
            @if($val = $printRange('ph'))
              <p class="text-2xl font-extrabold">{{ $val }}</p>
            @else
              <p class="text-2xl font-extrabold">—</p>
              <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Sin datos</p>
            @endif
          </div>
        </article>
      </div>

      <!-- Fila 2 -->
      <div class="mt-6 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">
        {{-- Temperatura del agua --}}
        <article class="card">
          <header class="flex items-center justify-between">
            <p class="kicker">Temperatura del agua</p>
            <i class="ri-temp-cold-line text-2xl text-emerald-500 dark:text-emerald-300"></i>
          </header>
          <div class="mt-3">
            @if($val = $printRange('temp_agua'))
              <p class="text-2xl font-extrabold">{{ $val }}</p>
            @else
              <p class="text-2xl font-extrabold">— °C</p>
              <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Sin datos</p>
            @endif
          </div>
        </article>

        {{-- ORP --}}
        <article class="card">
          <header class="flex items-center justify-between">
            <p class="kicker">ORP (potencial RedOx)</p>
            <i class="ri-bubble-chart-line text-2xl text-indigo-500 dark:text-indigo-300"></i>
          </header>
          <div class="mt-3">
            @if($val = $printRange('orp'))
              <p class="text-2xl font-extrabold">{{ $val }}</p>
            @else
              <p class="text-2xl font-extrabold">— mV</p>
              <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Sin datos</p>
            @endif
          </div>
        </article>
        <article class="card">
          <header class="flex items-center justify-between">
            <p class="kicker">Nivel del agua</p>
            <i class="ri-water-flash-line text-2xl text-sky-500 dark:text-sky-300" aria-hidden="true"></i>
          </header>
          <div class="mt-3">
            @if($val = $printRange('ultrasonico'))
              <p class="text-2xl font-extrabold">{{ $val }}</p>
            @else
              <p class="text-2xl font-extrabold">— cm</p>
              <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Sin datos</p>
            @endif
          </div>
        </article>
      </div>
    </div>
  </section>

  <!-- Guía de cultivo -->
  <section id="guia" class="landing-section py-16 scroll-mt-24">
    <div class="max-w-7xl mx-auto px-4 sm:px-6">
      <div class="mb-8 text-center">
        <h2 class="text-3xl font-bold">Guía de cultivo por especie</h2>
        <p class="muted mt-2">Rangos de configuración y referencias orientativas por hortaliza. Los tiempos varían según las condiciones del cultivo.</p>
      </div>

      <div class="grid md:grid-cols-2 lg:grid-cols-3 gap-6">
        {{-- Lechuga (id 1) --}}
        <article class="card">
          <header class="flex items-center justify-between">
            <h3 class="font-semibold">Lechuga</h3>
            <span class="pill pill-emerald">Fácil</span>
          </header>
          <ul class="mt-3 text-sm muted space-y-2">
            <li>• <b>Germinación:</b> 2–4 días en esponja.</li>
            <li>• <b>Trasplante:</b> raíz 1–2 cm.</li>
            <li>
              • <b>pH:</b> {{ $guide['lettuce']['ph'] ?? 'Sin datos' }}
              · <b>Temp agua:</b> {{ $guide['lettuce']['temp_agua'] ?? 'Sin datos' }}
            </li>
            <li>• <b>ORP:</b> {{ $guide['lettuce']['orp'] ?? 'Sin datos' }}</li>
            <li>• <b>Luz:</b> 12–16 h · LED medio</li>
            <li>• <b>Nutrientes:</b> Micro/Grow/Bloom según el plan de cultivo</li>
            <li>• <b>Cosecha:</b> 30–45 días</li>
          </ul>
        </article>

        {{-- Espinaca (id 2) --}}
        <article class="card">
          <header class="flex items-center justify-between">
            <h3 class="font-semibold">Espinaca</h3>
            <span class="pill pill-sky">Follaje</span>
          </header>
          <ul class="mt-3 text-sm muted space-y-2">
            <li>• <b>Germinación:</b> 5–8 días (remojo previo opcional).</li>
            <li>
              • <b>pH:</b> {{ $guide['spinach']['ph'] ?? 'Sin datos' }}
              · <b>Temp agua:</b> {{ $guide['spinach']['temp_agua'] ?? 'Sin datos' }}
            </li>
            <li>• <b>ORP:</b> {{ $guide['spinach']['orp'] ?? 'Sin datos' }}</li>
            <li>• <b>Luz:</b> 12–14 h · ambiente fresco</li>
            <li>• <b>Nutrientes:</b> Micro/Grow/Bloom según el plan de cultivo</li>
            <li>• <b>Cosecha:</b> 35–50 días (corte por hojas)</li>
          </ul>
        </article>

        {{-- Acelga (id 3) --}}
        <article class="card">
          <header class="flex items-center justify-between">
            <h3 class="font-semibold">Acelga</h3>
            <span class="pill pill-emerald">Rústica</span>
          </header>
          <ul class="mt-3 text-sm muted space-y-2">
            <li>• <b>Germinación:</b> 5–7 días.</li>
            <li>
              • <b>pH:</b> {{ $guide['chard']['ph'] ?? 'Sin datos' }}
              · <b>Temp agua:</b> {{ $guide['chard']['temp_agua'] ?? 'Sin datos' }}
            </li>
            <li>• <b>ORP:</b> {{ $guide['chard']['orp'] ?? 'Sin datos' }}</li>
            <li>• <b>Luz:</b> 12–14 h · tolera ligeros calores</li>
            <li>• <b>Nutrientes:</b> Micro/Grow/Bloom según el plan de cultivo</li>
            <li>• <b>Cosecha:</b> 45–60 días (cortes sucesivos)</li>
          </ul>
        </article>

        {{-- Rúcula / Arúgula (id 4) --}}
        <article class="card">
          <header class="flex items-center justify-between">
            <h3 class="font-semibold">Rúcula</h3>
            <span class="pill pill-indigo">Rápida</span>
          </header>
          <ul class="mt-3 text-sm muted space-y-2">
            <li>• <b>Germinación:</b> 2–3 días.</li>
            <li>
              • <b>pH:</b> {{ $guide['arugula']['ph'] ?? 'Sin datos' }}
              · <b>Temp agua:</b> {{ $guide['arugula']['temp_agua'] ?? 'Sin datos' }}
            </li>
            <li>• <b>ORP:</b> {{ $guide['arugula']['orp'] ?? 'Sin datos' }}</li>
            <li>• <b>Luz:</b> 12–16 h</li>
            <li>• <b>Nutrientes:</b> Micro/Grow/Bloom según el plan de cultivo</li>
            <li>• <b>Cosecha:</b> 25–35 días</li>
          </ul>
        </article>

        {{-- Albahaca (id 5) --}}
        <article class="card">
          <header class="flex items-center justify-between">
            <h3 class="font-semibold">Albahaca</h3>
            <span class="pill pill-emerald">Aromática</span>
          </header>
          <ul class="mt-3 text-sm muted space-y-2">
            <li>• <b>Germinación:</b> 4–7 días.</li>
            <li>
              • <b>pH:</b> {{ $guide['basil']['ph'] ?? 'Sin datos' }}
              · <b>Temp agua:</b> {{ $guide['basil']['temp_agua'] ?? 'Sin datos' }}
            </li>
            <li>• <b>ORP:</b> {{ $guide['basil']['orp'] ?? 'Sin datos' }}</li>
            <li>• <b>Luz:</b> 14–16 h · luz alta</li>
            <li>• <b>Nutrientes:</b> Micro/Grow/Bloom según el plan de cultivo</li>
            <li>• <b>Cosecha:</b> 35–50 días (poda apical)</li>
          </ul>
        </article>

        {{-- Mostaza (id 6) --}}
        <article class="card">
          <header class="flex items-center justify-between">
            <h3 class="font-semibold">Mostaza</h3>
            <span class="pill pill-sky">Picante</span>
          </header>
          <ul class="mt-3 text-sm muted space-y-2">
            <li>• <b>Germinación:</b> 2–4 días.</li>
            <li>
              • <b>pH:</b> {{ $guide['mustard']['ph'] ?? 'Sin datos' }}
              · <b>Temp agua:</b> {{ $guide['mustard']['temp_agua'] ?? 'Sin datos' }}
            </li>
            <li>• <b>ORP:</b> {{ $guide['mustard']['orp'] ?? 'Sin datos' }}</li>
            <li>• <b>Luz:</b> 12–14 h</li>
            <li>• <b>Nutrientes:</b> Micro/Grow/Bloom según el plan de cultivo</li>
            <li>• <b>Cosecha:</b> 25–40 días (cortes sucesivos)</li>
          </ul>
        </article>
      </div>

    </div>
  </section>

  <!-- Footer -->
  <footer class="border-t border-slate-300 bg-white dark:border-white/15 dark:bg-slate-950 py-8">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 text-sm text-slate-600 dark:text-slate-400 flex flex-col sm:flex-row items-center justify-between gap-3">
      <p>&copy; <span id="y"></span> HydroBox. Todos los derechos reservados.</p>
      <div class="flex items-center gap-4">
        <a href="{{ route('login') }}" class="hover:text-slate-900 dark:hover:text-slate-200">Ingresar</a>
        <a href="{{ route('register') }}" class="hover:text-slate-900 dark:hover:text-slate-200">Registrarse</a>
        <button type="button"
        id="scrollTopBtn"
        class="inline-flex items-center gap-1 hover:text-slate-900 dark:hover:text-slate-200">
          <i class="ri-arrow-up-line"></i> Arriba
        </button>
      </div>
    </div>
  </footer>
  @include('components.alerts-component')
</body>
</html>
