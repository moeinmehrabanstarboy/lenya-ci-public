<section class="landing-public-stats relative z-10 border-y border-[#244334] bg-[#173529] text-white">
    <div class="mx-auto grid max-w-7xl divide-y divide-white/10 px-4 sm:px-6 sm:grid-cols-3 sm:divide-x sm:divide-y-0 sm:divide-x-reverse">
        @foreach ($stats as $stat)
            <div class="flex items-center justify-center gap-4 py-6 text-center sm:justify-start sm:px-8 sm:py-7 lg:px-12">
                <span class="flex size-11 shrink-0 items-center justify-center rounded-2xl border border-white/10 bg-white/[0.07] text-lg text-[#a8dfb2]">
                    @if ($loop->first) ◈ @elseif ($loop->last) ◌ @else ✳ @endif
                </span>
                <div class="text-right">
                    <div class="text-base font-black tracking-tight sm:text-lg">{{ $stat['value'] }}</div>
                    <div class="mt-1 text-xs text-white/60">{{ $stat['label'] }}</div>
                </div>
            </div>
        @endforeach
    </div>
</section>