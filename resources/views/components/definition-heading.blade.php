@props(['kind', 'title', 'description', 'returnRoute' => null, 'createRoute' => null, 'createLabel' => null])
<x-workspace-hero :title="$title" :description="$description" :secondary="true"
    :icon="$kind === 'calendar' ? 'ri-calendar-2-line' : 'ri-flow-chart'" class="mb-6">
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
</x-workspace-hero>
