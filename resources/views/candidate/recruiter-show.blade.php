<x-layout>
    <h1 class="mb-4 text-xl font-semibold">{{ $profile->user->name }}</h1>
    <x-card class="mb-4">
        <p class="font-medium">{{ $profile->headline ?? __('No headline provided') }}</p>
        <p>{{ $profile->location?->display_name ?? __('Location not specified') }}</p>
        @if($profile->experience_months !== null)
            <p>{{ trans_choice('recruitment.experience_months', $profile->experience_months, ['count' => \App\Services\Localization::number($profile->experience_months)]) }}</p>
        @endif
        <h2 class="mt-4 font-semibold">{{ __('Skills') }}</h2>
        <p>{{ $profile->skills->pluck('name')->implode(', ') ?: __('Not specified') }}</p>
    </x-card>
    <x-card class="mb-4">
        <h2 class="mb-2 font-semibold">{{ __('Education') }}</h2>
        @forelse($profile->educations as $education)
            <div class="mb-3">
                <p>{{ $education->qualification }} — {{ $education->institution }}</p>
                <p class="text-sm">{{ \App\Services\Localization::month($education->started_on) }} – {{ $education->ended_on ? \App\Services\Localization::month($education->ended_on) : __('Present') }}</p>
            </div>
        @empty
            <p>{{ __('Not specified.') }}</p>
        @endforelse
    </x-card>
    <x-card>
        <h2 class="mb-2 font-semibold">{{ __('Work experience') }}</h2>
        @forelse($profile->workExperiences as $experience)
            <div class="mb-3">
                <p>{{ $experience->title }} — {{ $experience->employer }}</p>
                <p class="text-sm">{{ \App\Services\Localization::month($experience->started_on) }} – {{ $experience->ended_on ? \App\Services\Localization::month($experience->ended_on) : __('Present') }}</p>
            </div>
        @empty
            <p>{{ __('Not specified.') }}</p>
        @endforelse
    </x-card>
</x-layout>
