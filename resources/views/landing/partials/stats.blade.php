<section class="border-y border-border/70 bg-muted/45">
    <div class="mx-auto grid max-w-7xl gap-6 px-4 py-8 sm:grid-cols-3 sm:px-6 sm:py-10">
        @foreach ($stats as $stat)
            <div class="flex items-center justify-center gap-4 text-center sm:justify-start sm:px-6">
                <span class="size-2 shrink-0 rounded-full bg-emerald-500"></span>
                <div>
                    <div class="text-xl font-black tracking-tight">{{ $stat['value'] }}</div>
                    <div class="mt-1 text-xs text-muted-foreground sm:text-sm">{{ $stat['label'] }}</div>
                </div>
            </div>
        @endforeach
    </div>
</section>