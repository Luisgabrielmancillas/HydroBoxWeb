@props(['title', 'description', 'icon', 'tone' => null, 'secondary' => false, 'wideExtras' => false])
@php($heading = $secondary ? 'h2' : 'h1')
<section {{ $attributes->class(['workspace-hero border border-slate-200 bg-white shadow-xs dark:border-slate-800 dark:bg-slate-900', 'view-tone-'.$tone => $tone]) }}
    @if ($wideExtras) data-wide-extras @endif>
    <div class="workspace-hero-intro">
        <span class="workspace-hero-icon" aria-hidden="true"><i class="{{ $icon }}"></i></span>
        <div class="min-w-0">
            <{{ $heading }} class="text-2xl font-black tracking-tight text-slate-900 dark:text-white sm:text-4xl">{{ $title }}</{{ $heading }}>
            <p class="mt-2 max-w-[65ch] text-sm leading-relaxed text-slate-600 dark:text-slate-300 sm:text-base">{{ $description }}</p>
        </div>
    </div>
    @if ($slot->isNotEmpty())
        <div class="workspace-hero-extras">{{ $slot }}</div>
    @endif
</section>
