@props(['href', 'variant' => 'primary', 'size' => 'md'])

@php
    $variants = [
        'primary' => 'bg-primary text-primary-foreground hover:bg-primary/90',
        'outline' => 'border bg-background hover:bg-accent hover:text-accent-foreground',
        'ghost' => 'hover:bg-accent hover:text-accent-foreground',
    ];
    $sizes = [
        'sm' => 'h-9 px-4 text-sm',
        'md' => 'h-10 px-5 text-sm',
        'lg' => 'h-12 px-8 text-base',
    ];
@endphp

<a href="{{ $href }}" {{ $attributes->class([
    'inline-flex items-center justify-center gap-2 rounded-md font-medium transition-colors',
    $variants[$variant],
    $sizes[$size],
]) }}>
    {{ $slot }}
</a>