<x-layout>
    @include('platform-admin.nav')
    <h1 class="mb-3 text-xl font-semibold">{{ $job->title }}</h1>
    <x-card class="mb-4">
        <p>{{ $job->company?->name ?? __('Unresolved company') }} · {{ $job->status->label() }}{{ $job->trashed() ? ' · '.__('Archived') : '' }}</p>
        <p class="my-3 whitespace-pre-wrap break-words">{{ $job->description }}</p>
        <p class="text-sm">{{ $job->location }} · {{ $job->compensationLabel() }}</p>
        <p class="mt-3 font-semibold">{{ $job->moderation_blocked_at ? __('On moderation hold') : __('Not on hold') }}</p>
        @if($job->moderation_reason)<p class="mt-1 break-words text-sm">{{ $job->moderation_reason }}</p>@endif
        <form method="POST" action="{{ route('platform-admin.hold', $job) }}" class="mt-3 space-y-2">
            @csrf @method('PATCH')
            <input type="hidden" name="revision" value="{{ $job->moderation_revision }}">
            <input type="hidden" name="blocked" value="{{ $job->moderation_blocked_at ? 0 : 1 }}">
            <label class="block text-sm">{{ __('Decision reason') }}
                <textarea name="reason" required maxlength="500" class="block w-full rounded border-slate-300"></textarea>
            </label>
            <x-button>{{ $job->moderation_blocked_at ? __('Release hold') : __('Hide listing') }}</x-button>
        </form>
    </x-card>
    <h2 class="mb-3 font-semibold">{{ __('Job reports') }}</h2>
    @forelse($reports as $report)
        <x-card class="mb-3">
            <p>{{ __('Report #') }}{{ $report->id }} · {{ __(ucfirst($report->reason)) }} · {{ __(ucfirst($report->status)) }}</p>
            <p class="text-sm whitespace-pre-wrap break-words">{{ $report->details }}</p>
            @if($report->status === 'open')
                <form method="POST" action="{{ route('platform-admin.resolve', $report) }}" class="mt-3 space-y-2">
                    @csrf @method('PATCH')
                    <select name="status" class="rounded border-slate-300"><option value="resolved">{{ __('Resolved') }}</option><option value="dismissed">{{ __('Dismissed') }}</option></select>
                    <label class="block text-sm">{{ __('Resolution') }}
                        <textarea name="resolution" required maxlength="500" class="block w-full rounded border-slate-300"></textarea>
                    </label>
                    <x-button>{{ __('Record decision') }}</x-button>
                </form>
            @else
                <p class="text-sm break-words">{{ $report->resolution }}</p>
            @endif
        </x-card>
    @empty
        <p>{{ __('No reports.') }}</p>
    @endforelse
    {{ $reports->links() }}
</x-layout>
