<x-layout>
    <div data-realtime="recruitment" data-recipient="{{ $job->company_id }}" hidden role="status" class="mb-3 rounded bg-blue-100 p-3 text-sm">{{ __('Recruitment activity changed.') }} <a href="" class="underline">{{ __('Refresh applications') }}</a></div>
    <h1 class="mb-6 text-xl font-semibold">
        {{ __('Applications for') }} {{ $job->title }}
    </h1>

    <a class="mb-4 inline-block text-sm underline" href="{{ route('employer-job-post.index', ['company_id' => $job->company_id]) }}">{{ __('Back to company jobs') }}</a>
    @if($job->trashed())
        <p class="mb-4 text-sm text-slate-600">{{ __('Archived job — status changes and reviews are read-only.') }}</p>
    @endif
    <form method="GET" action="{{ route('employer-job-post.applications', $job) }}" class="mb-6 flex items-end gap-2">
        <label class="text-sm">{{ __('Application status') }}
            <select class="block rounded border p-2" name="status">
                <option value="">{{ __('All statuses') }}</option>
                @foreach(\App\Enums\ApplicationStatus::cases() as $state)
                    <option value="{{ $state->value }}" @selected($status === $state)>{{ $state->label() }}</option>
                @endforeach
            </select>
        </label>
        <x-button>{{ __('Filter') }}</x-button>
    </form>
    @error('status') <p class="mb-4 text-sm text-red-700">{{ $message }}</p> @enderror
    @error('expected_status') <p class="mb-4 text-sm text-red-700">{{ $message }}</p> @enderror
    @error('applications') <p class="mb-4 text-sm text-red-700">{{ $message }}</p> @enderror
    @error('applications.*') <p class="mb-4 text-sm text-red-700">{{ $message }}</p> @enderror
    @error('confirmed') <p class="mb-4 text-sm text-red-700">{{ $message }}</p> @enderror

    @php
        $bulkTargets = \App\Enums\ApplicationStatus::bulkTargets();
        $eligibleForBulk = fn ($application) => !$job->trashed()
            && (int) $application->user_id !== (int) auth()->id()
            && count(array_filter($application->status->recruiterTransitions(), fn ($next) => in_array($next, $bulkTargets, true))) > 0;
    @endphp
    @if($applications->getCollection()->contains($eligibleForBulk))
        <x-card class="mb-4">
            <form id="bulk-application-status" method="POST" action="{{ route('employer-job-post.applications.bulk-status', $job) }}" class="space-y-2">
                @csrf
                @method('PATCH')
                <h2 class="font-medium">{{ __('Bulk status update') }}</h2>
                <p class="text-sm text-slate-600">{{ __('Select applications on this page that can move to the same status. Every selected transition must be valid or none will change.') }}</p>
                <label class="block text-sm">{{ __('Target status') }}
                    <select class="block rounded border p-2" name="status" required>
                        <option value="">{{ __('Select target') }}</option>
                        @foreach($bulkTargets as $target)
                            <option value="{{ $target->value }}">{{ $target->label() }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="flex items-center gap-2 text-sm">
                    <input type="checkbox" name="confirmed" value="1" required> {{ __('Apply the status to all selected applications') }}
                </label>
                <x-button>{{ __('Update selected') }}</x-button>
            </form>
        </x-card>
    @endif

    @forelse($applications as $application)
        <x-card class="mb-4">
            @if($eligibleForBulk($application))
                <label class="mb-2 flex items-center gap-2 text-sm">
                    <input type="checkbox" form="bulk-application-status" name="applications[{{ $application->id }}]"
                        value="{{ $application->status->value }}" @checked(old('applications.' . $application->id) === $application->status->value)>
                    {{ __('Select application') }}
                </label>
            @endif
            <div>{{ $application->user->name }}</div>
            @if((int) $application->user_id !== (int) auth()->id())
                <a class="text-sm text-indigo-700 underline" href="{{ route('job-applications.review', $application) }}">{{ __('Recruiter review') }}</a>
            @endif
            @if($application->user->candidateProfile)
                <a class="text-sm text-indigo-700 underline" href="{{ route('recruiter-candidates.show', [$job->company_id, $application->user->candidateProfile]) }}">{{ __('View candidate profile') }}</a>
            @endif
            <p class="text-sm font-semibold">{{ $application->status->label() }}</p>

            <div>
                {{ __('Expected salary:') }}
                {{ $application->compensationLabel() }}
            </div>

            <div>
                {{ \App\Services\Localization::relative($application->created_at) }}
            </div>

            @if(!$job->trashed() && (int) $application->user_id !== (int) auth()->id() && $application->status->recruiterTransitions())
                @include('employer_job_post.application-status-form')
            @endif

            @if( $application->cv_path && $application->status !== \App\Enums\ApplicationStatus::Withdrawn ) 
                <x-link-button
                    :href="route('job-applications.cv.download', $application)">
                    {{ __('Download CV') }}
                </x-link-button>
            @endif
        </x-card>
    @empty
        <p>{{ __('No matching applications.') }}</p>
    @endforelse

    {{ $applications->links() }}
</x-layout>