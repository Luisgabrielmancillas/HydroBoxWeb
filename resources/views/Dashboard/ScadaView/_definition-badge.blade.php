<span @class([
    'definition-badge',
    'bg-emerald-100 text-emerald-800 dark:bg-emerald-900 dark:text-emerald-200' => $rule['is_enabled'],
    'bg-slate-100 text-slate-700 dark:bg-slate-700 dark:text-slate-200' => ! $rule['is_enabled'],
])><i class="{{ $rule['is_enabled'] ? 'ri-play-circle-line' : 'ri-pause-circle-line' }}" aria-hidden="true"></i> {{ $rule['is_enabled'] ? $activeLabel : 'Pausada' }}</span>
