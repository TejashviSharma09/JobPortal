<x-layout>
    @include('platform-admin.nav')
    <h1 class="mb-4 text-xl font-semibold">{{ __('Reported jobs') }}</h1>
    <form method="GET" class="mb-4 flex gap-2">
        <select name="status" class="rounded border-slate-300">
            @foreach(['open', 'resolved', 'dismissed', 'all'] as $option)
                <option value="{{ $option }}" @selected($status === $option)>{{ __(ucfirst($option)) }}</option>
            @endforeach
        </select>
        <x-button>{{ __('Filter') }}</x-button>
    </form>
    @forelse($reports as $report)
        <x-card class="mb-2">
            <p class="font-semibold">{{ $report->job?->title ?? __('Job unavailable') }}</p>
            <p class="text-sm">#{{ $report->id }} · {{ __(ucfirst($report->reason)) }} · {{ __(ucfirst($report->status)) }}</p>
            <a class="underline text-indigo-700" href="{{ route('platform-admin.job', $report->job_id) }}">{{ __('Review report and job') }}</a>
        </x-card>
    @empty
        <p>{{ __('No matching reports.') }}</p>
    @endforelse
    {{ $reports->links() }}
</x-layout>
