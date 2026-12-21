<x-layout>
    <x-breadcrumbs class="mb-4" :links="['Jobs' => route('jobs.index'), $job->title => '' ]" />
    <x-job-card :$job >
        <p class="text-sm text-slate-500 mb-4">
            {!! nl2br(e($job->description)) !!}
        </p>

        @can("apply", $job)
            <x-link-button :href="route('job.application.create', $job)">
                Apply
            </x-link-button>
        @elseif(!auth()->check())
            <x-link-button :href="route('login')">Log in to apply</x-link-button>
        @else 
            <div class="pt-1 text-center text-sm font-medium text-slate-500 border-t border-t-slate-500 border-dotted">
                You already applied for this job. 
            </div>
        @endcan 
    </x-job-card>

    <x-card>
        <h2 class="mb-4 text-lg font-medium">
            More jobs posted by {{ $job->employer->company_name }}
        </h2>
        <div class="text-sm text-slate-500">
            {{-- @foreach ( $job->employer->jobs as $employerJob ) --}} 
            @foreach ( $relatedJobs as $employerJob )
                <div class="mb-4 flex justify-between">
                    <div>
                        <div class="text-slate-700">
                            <a href="{{ route("jobs.show", $employerJob) }}">
                                {{ $employerJob->title }}
                            </a>
                        </div>
                        <div class="text-sm">
                            {{ $employerJob->created_at->diffForHumans() }}
                        </div>
                    </div>
                    <div>${{ number_format($employerJob->salary) }}</div>
                </div>
            @endforeach
        </div>
    </x-card>
</x-layout>