<x-layout>
    <x-breadcrumbs class="mb-4" :links="[__('My Jobs') => '#']" />

    <div class="mb-8 flex items-center justify-between">
        <div>
            <h1 class="text-xl font-semibold">{{ $company->name }}</h1>
            <a class="text-sm text-indigo-600 underline" href="{{ route('recruiting-companies.index') }}">{{ __('Switch company') }}</a>
            <a class="ml-2 text-sm text-indigo-600 underline" href="{{ route('recruiter-dashboard.show', $company) }}">{{ __('Dashboard') }}</a>
            @can('update', $company)
                <a class="ml-2 text-sm text-indigo-600 underline" href="{{ route('company-profile.edit', $company) }}">{{ __('Company profile') }}</a>
            @endcan
            @can('manageRecruiters', $company)
                <a class="ml-2 text-sm text-indigo-600 underline" href="{{ route('company-members.index', $company) }}">{{ __('Members') }}</a>
            @endcan
        </div>
        <x-link-button :href="route('employer-job-post.create', ['company_id' => $company->id])">{{ __('Add new') }}</x-link-button>
    </div>

    <section class="mb-6 rounded border border-slate-200 bg-white p-4">
        <h2 class="mb-2 font-semibold">{{ __('Company totals (including archived jobs)') }}</h2>
        <p>{{ \App\Services\Localization::number($counts['jobs']) }} {{ __('jobs ·') }} {{ \App\Services\Localization::number($counts['applications']) }} {{ __('applications') }}</p>
        <ul class="mt-2 flex flex-wrap gap-4 text-sm">
            @foreach(\App\Enums\ApplicationStatus::cases() as $state)
                <li>{{ $state->label() }}: {{ \App\Services\Localization::number($counts['statuses'][$state->value]) }}</li>
            @endforeach
        </ul>
    </section>
    @if($digest)
        <p class="mb-4 text-sm text-slate-600">
            {{ __('Daily digest (') }}{{ $digest->data['day'] }} UTC): {{ trans_choice('recruitment.new_applications', $digest->data['new_applications'], ['count' => \App\Services\Localization::number($digest->data['new_applications'])]) }}
        </p>
    @endif
    <form method="GET" action="{{ route('employer-job-post.index') }}" class="mb-6 flex flex-wrap items-end gap-3">
        <input type="hidden" name="company_id" value="{{ $company->id }}">
        <label class="text-sm">{{ __('Search') }}
            <input type="search" name="search" maxlength="100" value="{{ $filters['search'] ?? '' }}" class="block rounded border p-2">
        </label>
        <label class="text-sm">{{ __('Job status') }}
            <select name="status" class="block rounded border p-2">
                <option value="">{{ __('All statuses') }}</option>
                @foreach(\App\Enums\JobStatus::cases() as $state)
                    <option value="{{ $state->value }}" @selected(($filters['status'] ?? '') === $state->value)>{{ $state->label() }}</option>
                @endforeach
            </select>
        </label>
        <label class="text-sm">{{ __('Archive') }}
            <select name="archive" class="block rounded border p-2">
                @foreach(['all' => 'All jobs', 'active' => 'Not archived', 'archived' => 'Archived'] as $value => $label)
                    <option value="{{ $value }}" @selected(($filters['archive'] ?? 'all') === $value)>{{ __($label) }}</option>
                @endforeach
            </select>
        </label>
        <x-button>{{ __('Filter') }}</x-button>
        <a class="text-sm underline" href="{{ route('employer-job-post.index', ['company_id' => $company->id]) }}">{{ __('Reset') }}</a>
    </form>
    @error('search') <p class="mb-4 text-sm text-red-700">{{ $message }}</p> @enderror
    @error('archive') <p class="mb-4 text-sm text-red-700">{{ $message }}</p> @enderror
    @error('status') <p class="mb-4 text-sm text-red-700">{{ $message }}</p> @enderror
    @error('expires_at') <p class="mb-4 text-sm text-red-700">{{ $message }}</p> @enderror

    @php($canApprove = auth()->user()->can('manageRecruiters', $company))
    @forelse ( $jobs as $job ) 
        <x-job-card :$job>

            <div class="mb-3 text-sm font-semibold">
                {{ $job->effectiveStatus()->label() }}{{ $job->trashed() ? ' · '.__('Archived') : '' }}{{ $job->moderation_blocked_at ? ' · '.__('Platform hold') : '' }}
            </div>
            @if($job->published_at)
                <p class="text-xs text-slate-500">{{ __('Published') }} {{ \App\Services\Localization::dateTime($job->published_at) }}</p>
            @endif
            @if($job->expires_at)
                <p class="text-xs text-slate-500">{{ __('Expires') }} {{ \App\Services\Localization::dateTime($job->expires_at) }}</p>
            @endif
            @if($job->closed_at)
                <p class="text-xs text-slate-500">{{ __('Closed') }} {{ \App\Services\Localization::dateTime($job->closed_at) }}</p>
            @endif
            @if($job->scheduled_publish_at && $job->status === \App\Enums\JobStatus::Scheduled)
                <p class="text-xs text-slate-500">{{ __('Scheduled') }} {{ \App\Services\Localization::dateTime($job->scheduled_publish_at) }}</p>
            @endif
            @if($job->rejection_reason)
                <p class="text-sm text-red-700">{{ __('Rejection reason:') }} {{ $job->rejection_reason }}</p>
            @endif
            <div class="my-3 flex flex-wrap gap-2">
                <x-link-button :href="route('employer-job-post.preview', $job)">
                    {{ $job->status === \App\Enums\JobStatus::PendingApproval ? __('Review posting') : __('Preview / lifecycle') }}
                </x-link-button>
                @if(!$job->trashed() && $job->effectiveStatus() === \App\Enums\JobStatus::Published)
                    <x-link-button :href="route('jobs.show', $job)">{{ __('View public job') }}</x-link-button>
                    <form method="POST" action="{{ route('employer-job-post.close', $job) }}">
                        @csrf
                        @method('PATCH')
                        <x-button>{{ __('Close') }}</x-button>
                    </form>
                @endif
                @if(!$job->trashed() && in_array($job->status, [\App\Enums\JobStatus::Draft, \App\Enums\JobStatus::Rejected], true))
                    <form method="POST" action="{{ route('employer-job-post.submit-review', $job) }}">
                        @csrf
                        @method('PATCH')
                        <x-button>{{ __('Submit for approval') }}</x-button>
                    </form>
                @endif
            </div>

            <div class="mb-4 text-sm text-slate-500">
                
                {{ trans_choice('recruitment.all_applications_count', $job->job_applications_count, ['count' => \App\Services\Localization::number($job->job_applications_count)]) }}
                <x-link-button :href="route('employer-job-post.applications', $job)">{{ __('View Applications') }}</x-link-button>
            </div>

            {{-- All rows are already authorized by the company query. Object policies
                 re-check membership independently on every direct request. --}}
            <div class="flex space-x-2 items-center">
                
                @if(!$job->trashed() && !$job->job_applications_count &&
                    (in_array($job->status, [\App\Enums\JobStatus::Draft, \App\Enums\JobStatus::Rejected], true)
                        || ($canApprove && $job->status === \App\Enums\JobStatus::Published)))
                    <x-link-button :href="route('employer-job-post.edit', $job)">{{ __('Edit') }}</x-link-button>
                @endif

                <form action="{{ route('employer-job-post.duplicate', $job) }}" method="POST">
                    @csrf
                    <x-button>{{ __('Duplicate as draft') }}</x-button>
                </form>

                @if($job->trashed())
                    <form action="{{ route('employer-job-post.restore', $job) }}" method="POST">
                        @csrf
                        @method('PATCH')
                        <x-button>{{ __('Restore') }}</x-button>
                    </form>
                @else
                    <form action="{{ route('employer-job-post.destroy', $job) }}" method="POST">
                        @csrf
                        @method('DELETE')

                        <x-button>{{ __('Archive') }}</x-button>
                    </form>
                @endif 

            </div>
        </x-job-card>
    @empty 
        <p>{{ __('No matching jobs.') }}</p>
    @endforelse 

    {{ $jobs->links() }}
    
    
</x-layout>