<form class="my-3 flex flex-wrap items-end gap-2" method="POST" action="{{ route('job-applications.status.update', $application) }}">
    @csrf
    @method('PATCH')
    <input type="hidden" name="expected_status" value="{{ $application->status->value }}">
    <label class="text-sm">Change status
        <select class="block rounded border p-2" name="status" required>
            <option value="">Select next status</option>
            @foreach($application->status->recruiterTransitions() as $next)
                <option value="{{ $next->value }}">{{ $next === \App\Enums\ApplicationStatus::InterviewScheduled ? 'Interview scheduled (manual)' : $next->label() }}</option>
            @endforeach
        </select>
    </label>
    <x-button>Update status</x-button>
    @if(in_array(\App\Enums\ApplicationStatus::InterviewScheduled, $application->status->recruiterTransitions(), true))
        <p class="w-full text-xs text-slate-600">Mark an interview already arranged externally. This does not create an interview appointment or reminder.</p>
    @endif
</form>
