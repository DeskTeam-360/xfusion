{{--
    A link that looks like a button, for page headers: <x-admin.action href="…" variant="primary|soft|warning|outline">Label</x-admin.action>
    Styled inline on purpose: the theme's .btn classes stretched these to full width and stacked them
    when placed in a header row.
--}}
@props(['href' => '#', 'variant' => 'soft'])
@php
    $look = [
        'primary' => 'background:#5d87ff;color:#fff;border:1px solid #5d87ff',
        'soft' => 'background:#ecf2ff;color:#4a6fe0;border:1px solid #ecf2ff',
        'warning' => 'background:#fef5e5;color:#b7791f;border:1px solid #fef5e5',
        'outline' => 'background:#fff;color:#4a6fe0;border:1px solid #c7d2fe',
    ][$variant] ?? 'background:#ecf2ff;color:#4a6fe0;border:1px solid #ecf2ff';
@endphp
<a href="{{ $href }}" {{ $attributes->merge(['style' => "display:inline-flex;align-items:center;gap:.4rem;flex:0 0 auto;width:auto;white-space:nowrap;padding:.5rem 1rem;border-radius:.5rem;font-size:.875rem;font-weight:600;line-height:1.25;text-decoration:none;{$look}"]) }}>{{ $slot }}</a>
