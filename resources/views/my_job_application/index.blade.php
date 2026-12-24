<x-layout>
    <x-breadcrumbs class="mb-4"
     :links="['My Job Applications' => '#']" />

    @forelse ($applications as $application) 
        @if (!$application->job)
            <x-card class="mb-4">
                <p>Job details are currently unavailable. Your application is preserved.</p>
                @can('delete', $application)
                    <form action="{{ route('my-job-applications.destroy', $application) }}" method="POST">
                        @csrf
                        @method('DELETE')
                        <x-button class="!bg-red-500 text-white">Cancel</x-button>
                    </form>
                @endcan
            </x-card>
            @continue
        @endif
        <x-job-card :job="$application->job">
            <p class="mb-2 text-sm font-medium">Job: {{ $application->job->effectiveStatus()->label() }}{{ $application->job->trashed() ? ' · Archived' : '' }}</p>
            <div class="flex items-center justify-between text-xs text-slate-500">
                <div>
                    <div>
                        Applied {{ $application->created_at?->diffForHumans() }}
                    </div>
                    <div>
                        Other {{ Str::plural("applicant", $application->job->job_applications_count - 1) }} - 
                        {{ $application->job->job_applications_count - 1 }}
                    </div>
                    <div>
                        Your asking salary {{ $application->compensationLabel() }}
                    </div>
                    <div>
                        @if($application->job->job_applications_avg_expected_salary !== null)
                            Average legacy asking salary {{ number_format($application->job->job_applications_avg_expected_salary) }} (units unspecified)
                        @endif
                    </div>
                </div>
                @can('delete', $application)
                    <div>
                        <form action="{{ route('my-job-applications.destroy', $application) }}" method="POST">
                            @csrf 
                            @method('DELETE')
                            <x-button class="!bg-red-500 text-white">Cancel</x-button>
                        </form>
                    </div>
                @endcan 
            </div>
        </x-job-card>
    @empty 
        <div class="rounded-md border border-dashed border-slate-300 p-8 bg-white">
            <div class="text-center font-medium">
                No job application yet
            </div>
            <div class="text-center">
                Go find some jobs <a class="underline" href="{{ route('jobs.index') }}">here!</a>
            </div>
        </div>
    @endforelse 

    {{ $applications->links() }}

</x-layout>