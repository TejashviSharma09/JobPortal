<x-layout>
    <a class="underline" href="{{ route('recruiter-dashboard.show', $company) }}">{{ __('Back to dashboard') }}</a>
    <h1 class="my-4 text-xl font-semibold">{{ $company->name }} {{ __('— CSV reports') }}</h1>
    @include('discovery.errors')
    @if(session('success')) <p class="mb-3">{{ session('success') }}</p> @endif
    @if(session('error')) <p class="mb-3 text-red-700">{{ session('error') }}</p> @endif
    <form method="POST" action="{{ route('recruitment-reports.store', $company) }}" class="mb-4 flex items-center gap-2">
        @csrf
        <input type="hidden" name="web" value="1">
        <label for="days">{{ __('Cohort window') }}</label>
        <select id="days" name="days" class="rounded border p-2">
            @foreach([7,30,90] as $days)
                <option value="{{ $days }}" @selected($days === 30)>{{ trans_choice('recruitment.days', $days, ['count' => \App\Services\Localization::number($days)]) }}</option>
            @endforeach
        </select>
        <button class="rounded bg-indigo-700 px-3 py-2 text-white">{{ __('Request CSV') }}</button>
    </form>
    <a href="{{ route('recruitment-reports.index', $company) }}" class="underline">{{ __('Refresh status') }}</a>
    @forelse($reports as $report)
        <x-card class="my-2">
            <p>{{ __('Report #') }}{{ $report->id }} · {{ trans_choice('recruitment.days', $report->cohort_days, ['count' => \App\Services\Localization::number($report->cohort_days)]) }} · {{ __(ucfirst($report->status)) }}</p>
            @if($report->status === 'completed')
                <a class="underline" href="{{ route('recruitment-reports.download', $report) }}">{{ __('Download CSV') }}</a>
            @endif
        </x-card>
    @empty
        <p class="mt-3">{{ __('No reports requested.') }}</p>
    @endforelse
    {{ $reports->links() }}
</x-layout>
