<x-layout>
    <x-breadcrumbs class="mb-4" :links="['My Jobs' => '#']" />

    <div class="mb-8 flex items-center justify-between">
        <div>
            <h1 class="text-xl font-semibold">{{ $company->name }}</h1>
            <a class="text-sm text-indigo-600 underline" href="{{ route('recruiting-companies.index') }}">Switch company</a>
            <a class="ml-2 text-sm text-indigo-600 underline" href="{{ route('recruiter-dashboard.show', $company) }}">Dashboard</a>
            @can('update', $company)
                <a class="ml-2 text-sm text-indigo-600 underline" href="{{ route('company-profile.edit', $company) }}">Company profile</a>
            @endcan
            @can('manageRecruiters', $company)
                <a class="ml-2 text-sm text-indigo-600 underline" href="{{ route('company-members.index', $company) }}">Members</a>
            @endcan
        </div>
        <x-link-button :href="route('employer-job-post.create', ['company_id' => $company->id])">Add new</x-link-button>
    </div>

    <section class="mb-6 rounded border border-slate-200 bg-white p-4">
        <h2 class="mb-2 font-semibold">Company totals (including archived jobs)</h2>
        <p>{{ $counts['jobs'] }} jobs · {{ $counts['applications'] }} applications</p>
        <ul class="mt-2 flex flex-wrap gap-4 text-sm">
            @foreach(\App\Enums\ApplicationStatus::cases() as $state)
                <li>{{ $state->label() }}: {{ $counts['statuses'][$state->value] }}</li>
            @endforeach
        </ul>
    </section>
    @if($digest)
        <p class="mb-4 text-sm text-slate-600">
            Daily digest ({{ $digest->data['day'] }} UTC): {{ $digest->data['new_applications'] }} new applications.
        </p>
    @endif
    <form method="GET" action="{{ route('employer-job-post.index') }}" class="mb-6 flex flex-wrap items-end gap-3">
        <input type="hidden" name="company_id" value="{{ $company->id }}">
        <label class="text-sm">Search
            <input type="search" name="search" maxlength="100" value="{{ $filters['search'] ?? '' }}" class="block rounded border p-2">
        </label>
        <label class="text-sm">Job status
            <select name="status" class="block rounded border p-2">
                <option value="">All statuses</option>
                @foreach(\App\Enums\JobStatus::cases() as $state)
                    <option value="{{ $state->value }}" @selected(($filters['status'] ?? '') === $state->value)>{{ $state->label() }}</option>
                @endforeach
            </select>
        </label>
        <label class="text-sm">Archive
            <select name="archive" class="block rounded border p-2">
                @foreach(['all' => 'All jobs', 'active' => 'Not archived', 'archived' => 'Archived'] as $value => $label)
                    <option value="{{ $value }}" @selected(($filters['archive'] ?? 'all') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <x-button>Filter</x-button>
        <a class="text-sm underline" href="{{ route('employer-job-post.index', ['company_id' => $company->id]) }}">Reset</a>
    </form>
    @error('search') <p class="mb-4 text-sm text-red-700">{{ $message }}</p> @enderror
    @error('archive') <p class="mb-4 text-sm text-red-700">{{ $message }}</p> @enderror
    @error('status') <p class="mb-4 text-sm text-red-700">{{ $message }}</p> @enderror
    @error('expires_at') <p class="mb-4 text-sm text-red-700">{{ $message }}</p> @enderror

    @php($canApprove = auth()->user()->can('manageRecruiters', $company))
    @forelse ( $jobs as $job ) 
        <x-job-card :$job>

            <div class="mb-3 text-sm font-semibold">
                {{ $job->effectiveStatus()->label() }}{{ $job->trashed() ? ' · Archived' : '' }}{{ $job->moderation_blocked_at ? ' · Platform hold' : '' }}
            </div>
            @if($job->published_at)
                <p class="text-xs text-slate-500">Published {{ $job->published_at->format('Y-m-d H:i') }} UTC</p>
            @endif
            @if($job->expires_at)
                <p class="text-xs text-slate-500">Expires {{ $job->expires_at->format('Y-m-d H:i') }} UTC</p>
            @endif
            @if($job->closed_at)
                <p class="text-xs text-slate-500">Closed {{ $job->closed_at->format('Y-m-d H:i') }} UTC</p>
            @endif
            @if($job->scheduled_publish_at && $job->status === \App\Enums\JobStatus::Scheduled)
                <p class="text-xs text-slate-500">Scheduled {{ $job->scheduled_publish_at->format('Y-m-d H:i') }} UTC</p>
            @endif
            @if($job->rejection_reason)
                <p class="text-sm text-red-700">Rejection reason: {{ $job->rejection_reason }}</p>
            @endif
            <div class="my-3 flex flex-wrap gap-2">
                <x-link-button :href="route('employer-job-post.preview', $job)">
                    {{ $job->status === \App\Enums\JobStatus::PendingApproval ? 'Review posting' : 'Preview / lifecycle' }}
                </x-link-button>
                @if(!$job->trashed() && $job->effectiveStatus() === \App\Enums\JobStatus::Published)
                    <x-link-button :href="route('jobs.show', $job)">View public job</x-link-button>
                    <form method="POST" action="{{ route('employer-job-post.close', $job) }}">
                        @csrf
                        @method('PATCH')
                        <x-button>Close</x-button>
                    </form>
                @endif
                @if(!$job->trashed() && in_array($job->status, [\App\Enums\JobStatus::Draft, \App\Enums\JobStatus::Rejected], true))
                    <form method="POST" action="{{ route('employer-job-post.submit-review', $job) }}">
                        @csrf
                        @method('PATCH')
                        <x-button>Submit for approval</x-button>
                    </form>
                @endif
            </div>

            <div class="mb-4 text-sm text-slate-500">
                
                {{ $job->job_applications_count }} Applications (all statuses)
                <x-link-button :href="route('employer-job-post.applications', $job)">View Applications</x-link-button>
            </div>

            {{-- All rows are already authorized by the company query. Object policies
                 re-check membership independently on every direct request. --}}
            <div class="flex space-x-2 items-center">
                
                @if(!$job->trashed() && !$job->job_applications_count &&
                    (in_array($job->status, [\App\Enums\JobStatus::Draft, \App\Enums\JobStatus::Rejected], true)
                        || ($canApprove && $job->status === \App\Enums\JobStatus::Published)))
                    <x-link-button :href="route('employer-job-post.edit', $job)">Edit</x-link-button>
                @endif

                <form action="{{ route('employer-job-post.duplicate', $job) }}" method="POST">
                    @csrf
                    <x-button>Duplicate as draft</x-button>
                </form>

                @if($job->trashed())
                    <form action="{{ route('employer-job-post.restore', $job) }}" method="POST">
                        @csrf
                        @method('PATCH')
                        <x-button>Restore</x-button>
                    </form>
                @else
                    <form action="{{ route('employer-job-post.destroy', $job) }}" method="POST">
                        @csrf
                        @method('DELETE')

                        <x-button>Archive</x-button>
                    </form>
                @endif 

            </div>
        </x-job-card>
    @empty 
        <p>No matching jobs.</p>
    @endforelse 

    {{ $jobs->links() }}
    
    
</x-layout>