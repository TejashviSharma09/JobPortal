<x-layout>
    <h1 class="mb-6 text-xl font-semibold">
        Applications for {{ $job->title }}
    </h1>

    @forelse($applications as $application)
        <x-card class="mb-4">
            <div>{{ $application->user->name }}</div>
            <p class="text-sm font-semibold">{{ $application->status->label() }}</p>

            <div>
                Expected salary:
                {{ $application->compensationLabel() }}
            </div>

            <div>
                {{ $application->created_at?->diffForHumans() }}
            </div>

            @if( $application->cv_path && $application->status !== \App\Enums\ApplicationStatus::Withdrawn ) 
                <x-link-button
                    :href="route('job-applications.cv.download', $application)">
                    Download CV
                </x-link-button>
            @endif
        </x-card>
    @empty
        <p>No applications yet.</p>
    @endforelse

    {{ $applications->links() }}
</x-layout>