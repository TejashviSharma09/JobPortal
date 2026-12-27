<x-layout>
    <div data-realtime="applications" data-recipient="{{ auth()->id() }}" data-auto-refresh="true" hidden role="status"></div>
    <x-breadcrumbs class="mb-4" :links="[__('My Job Applications') => '#']" />

    @error('status') <p class="mb-4 text-sm text-red-600">{{ $message }}</p> @enderror

    <section data-load-applications data-error="{{ __('Unable to load more applications. Please try again.') }}">
        <div data-application-list>
            @include('my_job_application.application-rows')
        </div>
        @if($applications->nextPageUrl())
            <a data-load-more href="{{ $applications->nextPageUrl() }}" class="block rounded-lg border border-indigo-700 bg-white p-3 text-center font-semibold text-indigo-700">{{ __('Load more applications') }}</a>
        @endif
        <p data-load-message class="mt-2 text-sm text-slate-600" role="status" aria-live="polite"></p>
        <noscript>{{ $applications->links() }}</noscript>
    </section>
    @vite('resources/js/pages/applications.js')


</x-layout>