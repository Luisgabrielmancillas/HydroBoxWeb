<a href="{{ route('alerts.index') }}" aria-label="Alertas" title="Alertas"
    data-alert-count-url="{{ route('alerts.open-count') }}"
    @if (request()->routeIs('alerts.index')) aria-current="page" @endif
    class="workspace-nav-link view-tone-rose relative h-9 min-w-9 justify-center rounded-lg border border-gray-300 p-0 hover:bg-gray-100 dark:border-gray-700 dark:hover:bg-gray-700">
    <i class="ri-notification-3-line" aria-hidden="true"></i>
    <span class="hidden absolute -right-1.5 -top-1.5 min-w-5 rounded-full bg-rose-700 px-1 text-center text-[11px] font-bold leading-5 text-white"
        data-alert-badge aria-hidden="true"></span>
</a>
