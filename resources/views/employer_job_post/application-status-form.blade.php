<form class="my-3 flex flex-wrap items-end gap-2" method="POST" action="{{ route('job-applications.status.update', $application) }}">
    @csrf
    @method('PATCH')
    <input type="hidden" name="expected_status" value="{{ $application->status->value }}">
    <label class="text-sm">{{ __('Change status') }}
        <select class="block rounded border p-2" name="status" required>
            <option value="">{{ __('Select next status') }}</option>
            @foreach($application->status->recruiterTransitions() as $next)
                @continue($next === \App\Enums\ApplicationStatus::InterviewScheduled)
                <option value="{{ $next->value }}">{{ $next->label() }}</option>
            @endforeach
        </select>
    </label>
    <x-button>{{ __('Update status') }}</x-button>
    @if($application->status === \App\Enums\ApplicationStatus::Shortlisted || $application->status === \App\Enums\ApplicationStatus::InterviewScheduled)
        <a class="w-full text-sm text-indigo-700 underline" href="{{ route('interviews.show', $application) }}">{{ __('Schedule or manage interviews') }}</a>
    @endif
</form>
