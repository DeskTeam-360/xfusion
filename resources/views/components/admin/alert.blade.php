{{--
    A boxed message for the admin pages: <x-admin.alert type="success|warning|info|error">…</x-admin.alert>
    The admin theme has no .alert classes, so the colours are set here (the box keeps its own light
    background and readable text in dark mode too).
--}}
@props(['type' => 'info'])
@php
    [$bg, $border, $ink] = [
        'success' => ['#f0fdf4', '#86efac', '#166534'],
        'warning' => ['#fffbeb', '#fcd34d', '#92400e'],
        'info' => ['#eff6ff', '#93c5fd', '#1e40af'],
        'error' => ['#fef2f2', '#fca5a5', '#991b1b'],
    ][$type] ?? ['#eff6ff', '#93c5fd', '#1e40af'];
@endphp
<div role="alert" {{ $attributes->merge(['style' => "margin-bottom:1rem;padding:.75rem 1rem;border:1px solid {$border};border-left-width:4px;border-radius:.5rem;background:{$bg};color:{$ink};font-size:.875rem;line-height:1.5"]) }}>
    {{ $slot }}
</div>
