<div class="space-y-2 text-sm">
    <p class="font-semibold">{{ __('Application:') }} {{ $application->status->label() }}</p>
    <p>{{ __('Applied') }} {{ \App\Services\Localization::relative($application->created_at) }}</p>
    <p>{{ __('Your asking salary:') }} {{ $application->compensationLabel() }}</p>
    @if($application->withdrawn_at)
        <p>{{ __('Withdrawn') }} {{ \App\Services\Localization::dateTime($application->withdrawn_at) }}</p>
    @endif
    <p><a class="underline text-indigo-600" href="{{ route('my-job-applications.history', $application) }}">{{ __('View status history') }}</a></p>
    <p><a class="underline text-indigo-600" href="{{ route('interviews.show', $application) }}">{{ __('Interviews') }}</a></p>
    @if($application->status->canWithdraw())
        @can('withdraw', $application)
            <form action="{{ route('my-job-applications.withdraw', $application) }}" method="POST">
                @csrf
                @method('PATCH')
                <p class="mb-2 text-xs text-slate-600">{{ __('Withdrawal is permanent for this job; you cannot apply again.') }}</p>
                <x-button>{{ __('Withdraw') }}</x-button>
            </form>
        @endcan
    @endif
</div>