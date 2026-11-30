@if (! $isFirstPage || $nextCursor !== null)
    <nav aria-label="Paginación" class="mt-6 flex flex-wrap justify-end gap-4">
        @unless ($isFirstPage)
            <a class="underline" href="{{ route($index) }}">Primera página</a>
        @endunless
        @if ($nextCursor !== null)
            <a class="font-semibold underline" rel="next" href="{{ route($index, ['cursor' => $nextCursor]) }}">Siguiente</a>
        @endif
    </nav>
@endif
