<x-layout>
    <div data-realtime="applications" data-recipient="{{ auth()->id() }}" data-auto-refresh="true" hidden role="status"></div>
    <x-breadcrumbs class="mb-4" :links="['My Job Applications' => route('my-job-applications.index'), 'Status history' => '#']" />
    <h1 class="mb-4 text-xl font-semibold">Application #{{ $application->id }} — status history</h1>
    <p class="mb-4 font-medium">Current status: {{ $application->status->label() }}</p>
    @forelse($history as $entry)
        <x-card class="mb-3">
            <p class="font-semibold">{{ $entry->from_status?->label() ?? 'Initial record' }} → {{ $entry->to_status->label() }}</p>
            <p class="text-sm">{{ $entry->occurred_at?->format('Y-m-d H:i:s') }} UTC</p>
            <p class="text-sm text-slate-500">{{ match($entry->source) {
                'recruiter' => 'Recruitment team',
                'candidate' => 'You',
                default => 'Recorded status',
            } }}</p>
        </x-card>
    @empty
        <p>No status history available.</p>
    @endforelse
    {{ $history->links() }}
</x-layout>
