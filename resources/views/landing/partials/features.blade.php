<section id="features" class="mx-auto max-w-6xl scroll-mt-20 px-4 py-20">
    <x-landing.section-heading title="هر چیزی که لازم داری" subtitle="امکانات اصلی نرم‌افزار در یک نگاه." />

    <div class="mt-14 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
        @foreach ($features as $feature)
            <div class="rounded-xl border bg-card p-6">
                <div class="flex size-9 items-center justify-center rounded-md bg-primary/10 text-sm font-bold text-primary">
                    {{ $loop->iteration }}
                </div>
                <h3 class="mt-4 text-lg font-semibold">{{ $feature['title'] }}</h3>
                <p class="mt-2 text-sm leading-7 text-muted-foreground">{{ $feature['text'] }}</p>
            </div>
        @endforeach
    </div>
</section>