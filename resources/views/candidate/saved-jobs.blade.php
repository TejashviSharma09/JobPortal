<x-layout>
    <h1 class="mb-4 text-xl font-semibold">Saved jobs</h1>
    @forelse($savedJobs as $saved)
        @if($saved->job)
            <x-job-card :job="$saved->job">
                <a class="text-indigo-700 underline" href="{{ route('jobs.show', $saved->job) }}">View job</a>
                @include('candidate.remove-saved-job', ['jobId' => $saved->job_id])
            </x-job-card>
        @else
            <x-card class="mb-4">
                <p>This job is no longer available.</p>
                @include('candidate.remove-saved-job', ['jobId' => $saved->job_id])
            </x-card>
        @endif
    @empty
        <p>No saved jobs. <a class="underline" href="{{ route('jobs.index') }}">Browse jobs</a>.</p>
    @endforelse
    {{ $savedJobs->links() }}
</x-layout>
