<x-layout>
    <div data-realtime="recruitment" data-recipient="{{ $company->id }}" hidden role="status" class="mb-3 rounded bg-blue-100 p-3 text-sm">{{ __('Recruitment activity changed.') }} <a href="" class="underline">{{ __('Refresh dashboard') }}</a></div>
    <p data-presence="{{ $company->id }}"
        data-presence-one="{{ trans_choice('recruitment.presence', 1, ['count' => ':count']) }}"
        data-presence-many="{{ trans_choice('recruitment.presence', 2, ['count' => ':count']) }}" hidden class="mb-3 text-sm"></p>
    <a class="mb-4 inline-block text-sm underline" href="{{ route('recruiter-candidates.index', $company) }}">{{ __('Search discoverable candidates') }}</a>
    @can('update', $company)<a class="mb-4 inline-block text-sm underline" href="{{ route('payments.history', $company) }}">{{ __('Payment history') }}</a>@endcan
    <div class="mb-5 flex flex-wrap items-center justify-between gap-2">
        <div>
            <h1 class="text-xl font-semibold">{{ $company->name }} {{ __('— Recruitment dashboard') }}</h1>
            <p class="text-sm">{{ $company->verified_at ? __('Verified company') : __('Company not verified') }}</p>
            <a class="text-sm text-indigo-700 underline" href="{{ route('recruiting-companies.index') }}">{{ __('Switch company') }}</a>
        </div>
        <x-link-button :href="route('employer-job-post.index', ['company_id' => $company->id])">{{ __('Manage jobs') }}</x-link-button>
    </div>

    <x-card class="mb-4">
        <div class="grid grid-cols-2 gap-3">
            <div><p class="text-sm">{{ __('Jobs (all time)') }}</p><p class="text-2xl font-semibold">{{ \App\Services\Localization::number($counts['jobs']) }}</p></div>
            <div><p class="text-sm">{{ __('Applications (all time)') }}</p><p class="text-2xl font-semibold">{{ \App\Services\Localization::number($counts['applications']) }}</p></div>
        </div>
        <h2 class="mt-4 font-medium">{{ __('Application pipeline') }}</h2>
        <ul class="mt-2 grid grid-cols-2 gap-2 text-sm">
            @foreach(\App\Enums\ApplicationStatus::cases() as $state)
                <li>{{ $state->label() }}: {{ \App\Services\Localization::number($counts['statuses'][$state->value]) }}</li>
            @endforeach
        </ul>
    </x-card>
    <x-card class="mb-4">
        <div class="flex flex-wrap gap-3 text-sm">
            <a class="underline" href="{{ route('recruiter-activity.index', $company) }}">{{ __('Activity history') }}</a>
            <a class="underline" href="{{ route('recruitment-reports.index', $company) }}">{{ __('CSV reports') }}</a>
        </div>
        <h2 class="mt-4 font-semibold">{{ __('Application conversion') }}</h2>
        <p class="text-sm">{{ __('Applications submitted within the selected window, and distinct applications that have ever reached each status.') }}</p>
        <form method="GET" class="my-3 flex items-center gap-2">
            <label for="days">{{ __('Window') }}</label>
            <select id="days" name="days" class="rounded border p-2">
                @foreach([7,30,90] as $days)
                    <option value="{{ $days }}" @selected($cohort['days'] === $days)>{{ trans_choice('recruitment.days', $days, ['count' => \App\Services\Localization::number($days)]) }}</option>
                @endforeach
            </select>
            <button class="rounded border px-3 py-2">{{ __('Apply') }}</button>
        </form>
        <p class="font-medium">{{ __('Submitted:') }} {{ \App\Services\Localization::number($cohort['submitted']) }} {{ __('· Hire conversion:') }} {{ $cohort['hire_rate'] === null ? __('N/A') : \App\Services\Localization::number($cohort['hire_rate'], 2).'%' }}</p>
        <ul class="mt-2 grid grid-cols-2 gap-2 text-sm">
            @foreach(\App\Enums\ApplicationStatus::cases() as $state)
                <li>{{ $state->label() }}: {{ \App\Services\Localization::number($cohort['reached'][$state->value]) }}</li>
            @endforeach
        </ul>
    </x-card>
    @can('manageRecruiters', $company)
        <x-card class="mb-4">
            <div class="flex flex-wrap gap-2">
                <x-link-button :href="route('company-profile.edit', $company)">{{ __('Company profile') }}</x-link-button>
                <x-link-button :href="route('company-members.index', $company)">{{ __('Manage members') }}</x-link-button>
                <x-link-button :href="route('company-invitations.index', $company)">{{ __('Invitations') }}</x-link-button>
            </div>
        </x-card>
    @endcan

    <h2 class="mb-3 text-lg font-medium">{{ __('Recent applications') }}</h2>
    @forelse($applications as $application)
        <x-card class="mb-2">
            <p class="font-medium">{{ $application->user?->name ?? __('Candidate unavailable') }}</p>
            <p class="text-sm">{{ $application->job?->title ?? __('Job unavailable') }} · {{ $application->status->label() }}</p>
            <p class="text-sm text-slate-600">{{ \App\Services\Localization::dateTime($application->created_at) }}</p>
            @if($application->job)
                <a class="text-sm text-indigo-700 underline" href="{{ route('employer-job-post.applications', $application->job_id) }}">{{ __('View job applications') }}</a>
            @endif
        </x-card>
    @empty
        <p>{{ __('No applications yet.') }}</p>
    @endforelse
    {{ $applications->links() }}
</x-layout>
