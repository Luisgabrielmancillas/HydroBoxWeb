@props(['kind', 'mobile' => false])
@php
    $calendar = $kind === 'calendar';
    $route = $calendar ? 'scada.automations.index' : 'scada.smart-rules';
    $active = request()->routeIs($calendar ? '*scada.automations.*' : '*scada.smart-rules*');
@endphp
<a href="{{ route($route) }}" @if($active) aria-current="page" @endif
   @class([
       'definition-nav-link',
       'definition-calendar' => $calendar,
       'definition-smart' => ! $calendar,
       'definition-nav-mobile' => $mobile,
       'definition-nav-desktop' => ! $mobile,
   ])>
    <i class="{{ $calendar ? 'ri-calendar-2-line' : 'ri-flow-chart' }}" aria-hidden="true"></i>
    <span>{{ $calendar ? 'Automatizaciones' : 'Reglas inteligentes' }}</span>
</a>
