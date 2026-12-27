<x-layout>
    <x-card class="space-y-4">
        <h1 class="text-xl font-semibold">{{ __('Company reviews') }}</h1>
        <div class="text-sm font-medium text-slate-700" translate="no">Google Maps</div>
        @if($reviews === null)
            <p role="status">{{ __('Google reviews are temporarily unavailable.') }}</p>
        @else
            <div class="rounded-lg bg-slate-100 p-4">
                @if($reviews['rating'] !== null)
                    <p class="text-3xl font-bold">{{ $reviews['rating'] }} <span class="text-lg text-amber-600">★</span></p>
                    <p class="text-sm">{{ $reviews['count'] }} {{ __('Google ratings') }}</p>
                @else
                    <p>{{ __('No rating available.') }}</p>
                @endif
            </div>
            @foreach($reviews['reviews'] as $review)
                <article class="space-y-2 border-t pt-4">
                    <div class="flex justify-between gap-3">
                        <p class="font-semibold">
                            @if($review['author_url'])<a href="{{ $review['author_url'] }}" target="_blank" rel="noopener noreferrer">{{ $review['author'] }}</a>@else{{ $review['author'] }}@endif
                        </p>
                        <span class="text-amber-700">{{ $review['rating'] }} ★</span>
                    </div>
                    <p class="text-xs text-slate-500">{{ $review['time'] }} @if($review['visit']) · {{ __('Visited') }} {{ $review['visit'] }} @endif</p>
                    <p class="whitespace-pre-line text-sm">{{ $review['text'] }}</p>
                    @if($review['url'])<a class="text-sm underline" href="{{ $review['url'] }}" target="_blank" rel="noopener noreferrer">{{ __('Read on Google Maps') }}</a>@endif
                </article>
            @endforeach
            @foreach($reviews['attributions'] as $attribution)
                <p class="text-xs">@if($attribution['url'])<a href="{{ $attribution['url'] }}" target="_blank" rel="noopener noreferrer">{{ $attribution['name'] }}</a>@else{{ $attribution['name'] }}@endif</p>
            @endforeach
            @if($reviews['url'])<a href="{{ $reviews['url'] }}" class="underline" target="_blank" rel="noopener noreferrer">{{ __('See all Google reviews') }}</a>@endif
        @endif
        <p class="text-xs text-slate-600">{{ __('Reviews are supplied by Google Maps and are not verified employee experiences.') }} <a href="https://support.google.com/contributionpolicy/answer/7400114" class="underline" target="_blank" rel="noopener noreferrer">{{ __('Google review policy') }}</a> <a href="https://policies.google.com/privacy" class="underline" target="_blank" rel="noopener noreferrer">{{ __('Google privacy policy') }}</a></p>
    </x-card>
</x-layout>
