<x-layout>
    <h1 class="mb-4 text-xl font-semibold">Recommended jobs</h1>
    <p class="mb-4 text-sm">Recommendations use your selected skills and exclude jobs you already applied for. They refresh daily and are private to you.</p>
    @include('discovery.errors')
    @if($profile)
        <form method="POST" action="{{ route('recommendations.update') }}" class="mb-4">
            @csrf
            @method('PATCH')
            <input type="hidden" name="enabled" value="{{ $profile->recommendations_enabled ? 0 : 1 }}">
            <x-button>{{ $profile->recommendations_enabled ? 'Disable recommendations' : 'Enable recommendations' }}</x-button>
        </form>
        @if($profile->recommendations_enabled)
            @forelse($jobs as $job)
                <x-job-card :$job>
                    <p class="text-sm">{{ $job->match_count }} matching {{ Str::plural('skill', $job->match_count) }}</p>
                    <x-link-button :href="route('jobs.show', $job)">View job</x-link-button>
                </x-job-card>
            @empty
                <p>No recommendations yet. Add skills to your candidate profile; new matches appear after the next successful refresh.</p>
            @endforelse
            {{ $jobs->links() }}
        @endif
    @else
        <p><a class="underline" href="{{ route('candidate-profile.edit') }}">Create your candidate profile</a> to enable recommendations.</p>
    @endif
</x-layout>
