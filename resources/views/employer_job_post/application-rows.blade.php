@php
    $bulkTargets = \App\Enums\ApplicationStatus::bulkTargets();
    $eligibleForBulk = fn ($application) => !$job->trashed()
        && (int) $application->user_id !== (int) auth()->id()
        && count(array_filter($application->status->recruiterTransitions(), fn ($next) => in_array($next, $bulkTargets, true))) > 0;
@endphp
    @forelse($applications as $application)
        <div data-application-id="{{ $application->id }}">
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
        </div>
    @empty
        <p>{{ __('No matching applications.') }}</p>
    @endforelse
