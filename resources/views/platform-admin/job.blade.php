<x-layout>
    @include('platform-admin.nav')
    <h1 class="mb-3 text-xl font-semibold">{{ $job->title }}</h1>
    <x-card class="mb-4">
        <p>{{ $job->company?->name ?? 'Unresolved company' }} · {{ $job->status->label() }}{{ $job->trashed() ? ' · Archived' : '' }}</p>
        <p class="my-3 whitespace-pre-wrap break-words">{{ $job->description }}</p>
        <p class="text-sm">{{ $job->location }} · {{ $job->compensationLabel() }}</p>
        <p class="mt-3 font-semibold">{{ $job->moderation_blocked_at ? 'On moderation hold' : 'Not on hold' }}</p>
        @if($job->moderation_reason)<p class="mt-1 break-words text-sm">{{ $job->moderation_reason }}</p>@endif
        <form method="POST" action="{{ route('platform-admin.hold', $job) }}" class="mt-3 space-y-2">
            @csrf @method('PATCH')
            <input type="hidden" name="revision" value="{{ $job->moderation_revision }}">
            <input type="hidden" name="blocked" value="{{ $job->moderation_blocked_at ? 0 : 1 }}">
            <label class="block text-sm">Decision reason
                <textarea name="reason" required maxlength="500" class="block w-full rounded border-slate-300"></textarea>
            </label>
            <x-button>{{ $job->moderation_blocked_at ? 'Release hold' : 'Hide listing' }}</x-button>
        </form>
    </x-card>
    <h2 class="mb-3 font-semibold">Job reports</h2>
    @forelse($reports as $report)
        <x-card class="mb-3">
            <p>Report #{{ $report->id }} · {{ ucfirst($report->reason) }} · {{ ucfirst($report->status) }}</p>
            <p class="text-sm whitespace-pre-wrap break-words">{{ $report->details }}</p>
            @if($report->status === 'open')
                <form method="POST" action="{{ route('platform-admin.resolve', $report) }}" class="mt-3 space-y-2">
                    @csrf @method('PATCH')
                    <select name="status" class="rounded border-slate-300"><option value="resolved">Resolved</option><option value="dismissed">Dismissed</option></select>
                    <label class="block text-sm">Resolution
                        <textarea name="resolution" required maxlength="500" class="block w-full rounded border-slate-300"></textarea>
                    </label>
                    <x-button>Record decision</x-button>
                </form>
            @else
                <p class="text-sm break-words">{{ $report->resolution }}</p>
            @endif
        </x-card>
    @empty
        <p>No reports.</p>
    @endforelse
    {{ $reports->links() }}
</x-layout>
