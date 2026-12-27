<x-layout>
    <div data-realtime="applications" data-recipient="{{ auth()->id() }}" data-auto-refresh="true" hidden role="status"></div>
    <x-breadcrumbs class="mb-4" :links="[__('My Job Applications') => route('my-job-applications.index'), __('Status history') => '#']" />
    <h1 class="mb-4 text-xl font-semibold">{{ __('Application #') }}{{ $application->id }} {{ __('— status history') }}</h1>
    <p class="mb-4 font-medium">{{ __('Current status:') }} {{ $application->status->label() }}</p>
    @forelse($history as $entry)
        <x-card class="mb-3">
            <p class="font-semibold">{{ $entry->from_status?->label() ?? __('Initial record') }} → {{ $entry->to_status->label() }}</p>
            <p class="text-sm">{{ \App\Services\Localization::dateTime($entry->occurred_at) }}</p>
            <p class="text-sm text-slate-500">{{ match($entry->source) {
                'recruiter' => __('Recruitment team'),
                'candidate' => __('You'),
                default => __('Recorded status'),
            } }}</p>
        </x-card>
    @empty
        <p>{{ __('No status history available.') }}</p>
    @endforelse
    {{ $history->links() }}
</x-layout>
