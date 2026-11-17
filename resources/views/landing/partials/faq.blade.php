<section id="faq" class="mx-auto max-w-3xl scroll-mt-20 px-4 py-20">
    <x-landing.section-heading title="سوالات متداول" />

    <div class="mt-10">
        @foreach ($faqs as $faq)
            <details class="group border-b py-4">
                <summary class="flex cursor-pointer list-none items-center justify-between font-medium [&::-webkit-details-marker]:hidden">
                    {{ $faq['q'] }}
                    <span class="text-xl text-muted-foreground transition-transform group-open:rotate-45">+</span>
                </summary>
                <p class="mt-3 leading-7 text-muted-foreground">{{ $faq['a'] }}</p>
            </details>
        @endforeach
    </div>
</section>