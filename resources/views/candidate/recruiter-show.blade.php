<x-layout>
    <h1 class="mb-4 text-xl font-semibold">{{ $profile->user->name }}</h1>
    <x-card class="mb-4">
        <p class="font-medium">{{ $profile->headline ?? 'No headline provided' }}</p>
        <p>{{ $profile->location?->display_name ?? 'Location not specified' }}</p>
        @if($profile->experience_months !== null)
            <p>{{ $profile->experience_months }} months of experience</p>
        @endif
        <h2 class="mt-4 font-semibold">Skills</h2>
        <p>{{ $profile->skills->pluck('name')->implode(', ') ?: 'Not specified' }}</p>
    </x-card>
    <x-card class="mb-4">
        <h2 class="mb-2 font-semibold">Education</h2>
        @forelse($profile->educations as $education)
            <div class="mb-3">
                <p>{{ $education->qualification }} — {{ $education->institution }}</p>
                <p class="text-sm">{{ $education->started_on->format('M Y') }} – {{ $education->ended_on?->format('M Y') ?? 'Present' }}</p>
            </div>
        @empty
            <p>Not specified.</p>
        @endforelse
    </x-card>
    <x-card>
        <h2 class="mb-2 font-semibold">Work experience</h2>
        @forelse($profile->workExperiences as $experience)
            <div class="mb-3">
                <p>{{ $experience->title }} — {{ $experience->employer }}</p>
                <p class="text-sm">{{ $experience->started_on->format('M Y') }} – {{ $experience->ended_on?->format('M Y') ?? 'Present' }}</p>
            </div>
        @empty
            <p>Not specified.</p>
        @endforelse
    </x-card>
</x-layout>
