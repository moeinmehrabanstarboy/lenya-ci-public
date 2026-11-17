@props(['title', 'subtitle' => null])

<div class="mx-auto max-w-2xl text-center">
    <h2 class="text-3xl font-bold md:text-4xl">{{ $title }}</h2>
    @if ($subtitle)
        <p class="mt-4 leading-8 text-muted-foreground">{{ $subtitle }}</p>
    @endif
</div>