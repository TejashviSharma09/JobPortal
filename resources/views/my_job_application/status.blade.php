<div class="space-y-2 text-sm">
    <p class="font-semibold">Application: {{ $application->status->label() }}</p>
    <p>Applied {{ $application->created_at?->diffForHumans() }}</p>
    <p>Your asking salary: {{ $application->compensationLabel() }}</p>
    @if($application->withdrawn_at)
        <p>Withdrawn {{ $application->withdrawn_at->format('Y-m-d H:i') }} UTC</p>
    @endif
    <p><a class="underline text-indigo-600" href="{{ route('my-job-applications.history', $application) }}">View status history</a></p>
    <p><a class="underline text-indigo-600" href="{{ route('interviews.show', $application) }}">Interviews</a></p>
    @if($application->status->canWithdraw())
        @can('withdraw', $application)
            <form action="{{ route('my-job-applications.withdraw', $application) }}" method="POST">
                @csrf
                @method('PATCH')
                <p class="mb-2 text-xs text-slate-600">Withdrawal is permanent for this job; you cannot apply again.</p>
                <x-button>Withdraw</x-button>
            </form>
        @endcan
    @endif
</div>