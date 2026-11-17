<section class="border-y bg-muted/40">
    <div class="mx-auto grid max-w-6xl gap-8 px-4 py-12 text-center sm:grid-cols-3">
        @foreach ($stats as $stat)
            <div>
                <div class="text-3xl font-bold">{{ $stat['value'] }}</div>
                <div class="mt-1 text-sm text-muted-foreground">{{ $stat['label'] }}</div>
            </div>
        @endforeach
    </div>
</section>