@php($location = $job->locationRecord?->display_name ?? $job->location)
@if(filled($location) && $job->work_arrangement?->value !== 'remote')
    <x-card class="mb-4 space-y-4">
        <div class="flex items-start justify-between gap-3">
            <div>
                <h2 class="text-lg font-semibold">{{ __('Explore the job location') }}</h2>
                <p class="text-sm text-slate-600">{{ $location }} · {{ __('Approximate area, not an exact workplace address.') }}</p>
            </div>
            <a class="text-sm font-medium text-indigo-700 underline" href="https://www.google.com/maps/search/?api=1&amp;query={{ urlencode($location) }}" target="_blank" rel="noopener noreferrer">{{ __('Open map') }}</a>
        </div>
        @if(config('google_maps.embed_key'))
            <div data-job-map data-key="{{ config('google_maps.embed_key') }}" data-location="{{ $location }}" class="space-y-3">
                <div class="flex flex-wrap gap-2" aria-label="{{ __('Map views') }}">
                    @foreach(['place' => __('Location'), 'transit' => __('Nearby transit'), 'food' => __('Nearby cafés')] as $mode => $label)
                        <button type="button" data-map-mode="{{ $mode }}" aria-pressed="false" class="rounded-full border px-3 py-2 text-sm aria-pressed:bg-indigo-700 aria-pressed:text-white">{{ $label }}</button>
                    @endforeach
                </div>
                <div class="overflow-hidden rounded-xl border border-slate-200 bg-slate-50">
                    <iframe hidden data-map-frame title="{{ __('Interactive job location map') }}" class="h-72 w-full" loading="lazy" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe>
                </div>
                <p data-map-hint class="rounded-lg border border-dashed bg-slate-50 p-8 text-center text-sm text-slate-600">{{ __('Select a view to load Google Maps.') }}</p>
                <form data-directions class="grid gap-2 sm:grid-cols-[1fr_auto_auto]">
                    <label class="text-sm">{{ __('Commute from') }} <input name="origin" required maxlength="150" class="block w-full rounded border p-2" placeholder="{{ __('Enter an area or station') }}"></label>
                    <label class="text-sm">{{ __('Travel mode') }} <select name="mode" class="block rounded border p-2"><option value="transit">{{ __('Transit') }}</option><option value="driving">{{ __('Driving') }}</option><option value="walking">{{ __('Walking') }}</option></select></label>
                    <button class="self-end rounded bg-indigo-700 px-4 py-2 text-white">{{ __('Directions') }}</button>
                </form>
                <p class="text-xs text-slate-500">{{ __('Map and commute requests are sent to Google only when you interact with the map.') }} <a class="underline" href="https://policies.google.com/privacy" target="_blank" rel="noopener noreferrer">{{ __('Google privacy policy') }}</a></p>
            </div>
            @vite('resources/js/pages/job-location.js')
        @endif
    </x-card>
@endif
