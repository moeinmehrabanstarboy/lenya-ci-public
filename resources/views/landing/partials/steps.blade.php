<section id="how" class="scroll-mt-20 border-y bg-muted/40">
    <div class="mx-auto max-w-6xl px-4 py-20">
        <x-landing.section-heading title="چطور کار می‌کنه؟" subtitle="در سه قدم ساده شروع کن." />

        <div class="mt-14 grid gap-8 md:grid-cols-3">
            @foreach ($steps as $step)
                <div class="text-center">
                    <div class="mx-auto flex size-12 items-center justify-center rounded-full bg-primary text-lg font-bold text-primary-foreground">
                        {{ $loop->iteration }}
                    </div>
                    <h3 class="mt-4 text-lg font-semibold">{{ $step['title'] }}</h3>
                    <p class="mt-2 text-sm leading-7 text-muted-foreground">{{ $step['text'] }}</p>
                </div>
            @endforeach
        </div>
    </div>
</section>