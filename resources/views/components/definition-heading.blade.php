@props(['kind', 'title', 'description', 'returnRoute' => null, 'createRoute' => null, 'createLabel' => null])
<section class="definition-hero shadow-xs">
    <div class="flex min-w-0 items-start gap-4 sm:items-center">
        <span class="definition-hero-icon" aria-hidden="true"><i class="{{ $kind === 'calendar' ? 'ri-calendar-2-line' : 'ri-flow-chart' }}"></i></span>
        <div class="min-w-0">
            <h2 class="text-2xl font-black tracking-tight sm:text-4xl">{{ $title }}</h2>
            <p class="definition-muted mt-2 max-w-[55ch] text-sm leading-relaxed sm:text-base">{{ $description }}</p>
        </div>
    </div>
    @if ($returnRoute)
        <a href="{{ route($returnRoute) }}" class="definition-action">
            <i class="ri-arrow-left-line" aria-hidden="true"></i> Volver
        </a>
    @elseif ($createRoute)
        @can('manage-automation-definitions')
            <a href="{{ route($createRoute) }}" class="definition-action definition-primary">
                <i class="ri-add-line" aria-hidden="true"></i> {{ $createLabel }}
            </a>
        @endcan
    @endif
</section>
