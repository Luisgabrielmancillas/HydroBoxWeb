@props(['title', 'tone', 'selectedCrop' => null])
<div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
    <div class="view-tone-{{ $tone }}">
        <p class="view-accent text-xs font-semibold uppercase tracking-[0.25em]">HydroBox</p>
        <h1 class="text-2xl font-bold tracking-tight text-slate-900 dark:text-white">{{ $title }}</h1>
    </div>
    <span class="inline-flex w-fit max-w-full flex-wrap items-center gap-2 rounded-full border border-emerald-200 bg-emerald-50 px-4 py-2 text-sm font-semibold text-emerald-700 shadow-xs dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-300">
        <span class="h-2 w-2 shrink-0 rounded-full bg-emerald-500" aria-hidden="true"></span>
        Hortaliza seleccionada: <b class="min-w-0 break-words">{{ $selectedCrop->nombre ?? 'Sin selección' }}</b>
    </span>
</div>
