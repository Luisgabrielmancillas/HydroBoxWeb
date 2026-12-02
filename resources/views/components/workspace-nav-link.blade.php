@props(['item', 'mobile' => false])
@php
    $active = request()->routeIs($item['match'] ?? $item['route']);
@endphp
<a href="{{ route($item['route']) }}" @if ($active) aria-current="page" @endif
    @class(['workspace-nav-link', 'workspace-nav-mobile' => $mobile, 'view-tone-'.$item['tone']])>
    <i class="{{ $item['icon'] }}" aria-hidden="true"></i>
    <span>{{ $item['label'] }}</span>
</a>
