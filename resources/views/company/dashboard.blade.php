<x-layout>
    <div data-realtime="recruitment" data-recipient="{{ $company->id }}" hidden role="status" class="mb-3 rounded bg-blue-100 p-3 text-sm">Recruitment activity changed. <a href="" class="underline">Refresh dashboard</a></div>
    <p data-presence="{{ $company->id }}" hidden class="mb-3 text-sm"></p>
    <a class="mb-4 inline-block text-sm underline" href="{{ route('recruiter-candidates.index', $company) }}">Search discoverable candidates</a>
    <div class="mb-5 flex flex-wrap items-center justify-between gap-2">
        <div>
            <h1 class="text-xl font-semibold">{{ $company->name }} — Recruitment dashboard</h1>
            <p class="text-sm">{{ $company->verified_at ? 'Verified company' : 'Company not verified' }}</p>
            <a class="text-sm text-indigo-700 underline" href="{{ route('recruiting-companies.index') }}">Switch company</a>
        </div>
        <x-link-button :href="route('employer-job-post.index', ['company_id' => $company->id])">Manage jobs</x-link-button>
    </div>

    <x-card class="mb-4">
        <div class="grid grid-cols-2 gap-3">
            <div><p class="text-sm">Jobs (all time)</p><p class="text-2xl font-semibold">{{ $counts['jobs'] }}</p></div>
            <div><p class="text-sm">Applications (all time)</p><p class="text-2xl font-semibold">{{ $counts['applications'] }}</p></div>
        </div>
        <h2 class="mt-4 font-medium">Application pipeline</h2>
        <ul class="mt-2 grid grid-cols-2 gap-2 text-sm">
            @foreach(\App\Enums\ApplicationStatus::cases() as $state)
                <li>{{ $state->label() }}: {{ $counts['statuses'][$state->value] }}</li>
            @endforeach
        </ul>
    </x-card>
    <x-card class="mb-4">
        <div class="flex flex-wrap gap-3 text-sm">
            <a class="underline" href="{{ route('recruiter-activity.index', $company) }}">Activity history</a>
            <a class="underline" href="{{ route('recruitment-reports.index', $company) }}">CSV reports</a>
        </div>
        <h2 class="mt-4 font-semibold">Application conversion</h2>
        <p class="text-sm">Applications submitted within the selected window, and distinct applications that have ever reached each status.</p>
        <form method="GET" class="my-3 flex items-center gap-2">
            <label for="days">Window</label>
            <select id="days" name="days" class="rounded border p-2">
                @foreach([7,30,90] as $days)
                    <option value="{{ $days }}" @selected($cohort['days'] === $days)>{{ $days }} days</option>
                @endforeach
            </select>
            <button class="rounded border px-3 py-2">Apply</button>
        </form>
        <p class="font-medium">Submitted: {{ $cohort['submitted'] }} · Hire conversion: {{ $cohort['hire_rate'] === null ? 'N/A' : $cohort['hire_rate'].'%' }}</p>
        <ul class="mt-2 grid grid-cols-2 gap-2 text-sm">
            @foreach(\App\Enums\ApplicationStatus::cases() as $state)
                <li>{{ $state->label() }}: {{ $cohort['reached'][$state->value] }}</li>
            @endforeach
        </ul>
    </x-card>
    @can('manageRecruiters', $company)
        <x-card class="mb-4">
            <div class="flex flex-wrap gap-2">
                <x-link-button :href="route('company-profile.edit', $company)">Company profile</x-link-button>
                <x-link-button :href="route('company-members.index', $company)">Manage members</x-link-button>
                <x-link-button :href="route('company-invitations.index', $company)">Invitations</x-link-button>
            </div>
        </x-card>
    @endcan

    <h2 class="mb-3 text-lg font-medium">Recent applications</h2>
    @forelse($applications as $application)
        <x-card class="mb-2">
            <p class="font-medium">{{ $application->user?->name ?? 'Candidate unavailable' }}</p>
            <p class="text-sm">{{ $application->job?->title ?? 'Job unavailable' }} · {{ $application->status->label() }}</p>
            <p class="text-sm text-slate-600">{{ $application->created_at?->format('Y-m-d H:i') }} UTC</p>
            @if($application->job)
                <a class="text-sm text-indigo-700 underline" href="{{ route('employer-job-post.applications', $application->job_id) }}">View job applications</a>
            @endif
        </x-card>
    @empty
        <p>No applications yet.</p>
    @endforelse
    {{ $applications->links() }}
</x-layout>
