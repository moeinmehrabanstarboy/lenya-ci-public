@props(['href', 'variant' => 'primary', 'size' => 'md'])

@php
    $variants = [
        'primary' => 'bg-primary text-primary-foreground hover:bg-primary/90',
        'outline' => 'border bg-background hover:bg-accent hover:text-accent-foreground',
        'ghost' => 'hover:bg-accent hover:text-accent-foreground',
    ];
    $sizes = [
        'sm' => 'h-11 px-4 text-sm',
        'md' => 'h-11 px-5 text-sm',
        'lg' => 'h-12 px-8 text-base',
    ];
@endphp

<a href="{{ $href }}" {{ $attributes->class([
    'inline-flex min-w-11 items-center justify-center gap-2 rounded-xl font-semibold transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#65a978]',
    $variants[$variant],
    $sizes[$size],
]) }}>
    {{ $slot }}
</a>