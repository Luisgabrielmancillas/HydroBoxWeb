@props(['title', 'kind', 'selectedCrop' => null, 'form' => false])
@php($tone = $kind === 'calendar' ? 'teal' : 'orange')
<x-app-layout :title="$title . ' | HydroBox'">
    <x-slot name="header">
        <x-definition-view-header :title="$title" :tone="$tone" :selected-crop="$selectedCrop" />
    </x-slot>
    <div class="min-h-screen bg-slate-50 px-4 py-6 dark:bg-slate-950 sm:px-6 lg:px-8">
        <section @class(['definition-page mx-auto', 'view-tone-'.$tone, 'max-w-3xl' => $form, 'max-w-7xl' => ! $form])>
            {{ $slot }}
        </section>
    </div>
</x-app-layout>
