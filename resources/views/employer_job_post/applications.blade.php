<x-layout>
    <h1 class="mb-6 text-xl font-semibold">
        Applications for {{ $job->title }}
    </h1>

    <a class="mb-4 inline-block text-sm underline" href="{{ route('employer-job-post.index', ['company_id' => $job->company_id]) }}">Back to company jobs</a>
    @if($job->trashed())
        <p class="mb-4 text-sm text-slate-600">Archived job — status changes are disabled.</p>
    @endif
    <form method="GET" action="{{ route('employer-job-post.applications', $job) }}" class="mb-6 flex items-end gap-2">
        <label class="text-sm">Application status
            <select class="block rounded border p-2" name="status">
                <option value="">All statuses</option>
                @foreach(\App\Enums\ApplicationStatus::cases() as $state)
                    <option value="{{ $state->value }}" @selected($status === $state)>{{ $state->label() }}</option>
                @endforeach
            </select>
        </label>
        <x-button>Filter</x-button>
    </form>
    @error('status') <p class="mb-4 text-sm text-red-700">{{ $message }}</p> @enderror
    @error('expected_status') <p class="mb-4 text-sm text-red-700">{{ $message }}</p> @enderror

    @forelse($applications as $application)
        <x-card class="mb-4">
            <div>{{ $application->user->name }}</div>
            @if($application->user->candidateProfile)
                <a class="text-sm text-indigo-700 underline" href="{{ route('recruiter-candidates.show', [$job->company_id, $application->user->candidateProfile]) }}">View candidate profile</a>
            @endif
            <p class="text-sm font-semibold">{{ $application->status->label() }}</p>

            <div>
                Expected salary:
                {{ $application->compensationLabel() }}
            </div>

            <div>
                {{ $application->created_at?->diffForHumans() }}
            </div>

            @if(!$job->trashed() && $application->status->recruiterTransitions())
                <form class="my-3 flex flex-wrap items-end gap-2" method="POST" action="{{ route('job-applications.status.update', $application) }}">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="expected_status" value="{{ $application->status->value }}">
                    <label class="text-sm">Change status
                        <select class="block rounded border p-2" name="status" required>
                            <option value="">Select next status</option>
                            @foreach($application->status->recruiterTransitions() as $next)
                                <option value="{{ $next->value }}">{{ $next->label() }}</option>
                            @endforeach
                        </select>
                    </label>
                    <x-button>Update status</x-button>
                </form>
            @endif

            @if( $application->cv_path && $application->status !== \App\Enums\ApplicationStatus::Withdrawn ) 
                <x-link-button
                    :href="route('job-applications.cv.download', $application)">
                    Download CV
                </x-link-button>
            @endif
        </x-card>
    @empty
        <p>No matching applications.</p>
    @endforelse

    {{ $applications->links() }}
</x-layout>