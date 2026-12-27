<x-layout>
    <h1 class="mb-4 text-xl font-semibold">{{ __('Candidate search —') }} {{ $company->name }}</h1>
    <x-card class="mb-4">
        <form method="GET" action="{{ route('recruiter-candidates.index', $company) }}" class="space-y-3">
            @include('discovery.errors')
            <label class="block">{{ __('Name or headline') }}
                <input class="block w-full rounded border-slate-300" name="search" value="{{ $filters['search'] ?? '' }}" maxlength="100">
            </label>
            <div class="grid grid-cols-2 gap-3">
                <label>{{ __('Minimum experience (months)') }}
                    <input type="number" min="0" max="720" class="block w-full rounded border-slate-300" name="min_months" value="{{ $filters['min_months'] ?? '' }}">
                </label>
                <label>{{ __('Maximum experience (months)') }}
                    <input type="number" min="0" max="720" class="block w-full rounded border-slate-300" name="max_months" value="{{ $filters['max_months'] ?? '' }}">
                </label>
            </div>
            <label class="block">{{ __('Location text') }}
                <input name="location" maxlength="100" class="block w-full rounded border-slate-300" value="{{ $filters['location'] ?? '' }}" placeholder="{{ __('City, region or country') }}">
            </label>
            @include('discovery.location-skills')
            <x-button>{{ __('Search candidates') }}</x-button>
            <a class="text-sm underline" href="{{ route('recruiter-candidates.index', $company) }}">{{ __('Clear') }}</a>
        </form>
    </x-card>
    @forelse($profiles as $profile)
        <x-card class="mb-3">
            <h2 class="font-semibold">{{ $profile->user->name }}</h2>
            <p>{{ $profile->headline }}</p>
            <p class="text-sm">{{ $profile->location?->display_name }} · {{ $profile->experience_months === null ? __('Unspecified') : trans_choice('recruitment.experience_months', $profile->experience_months, ['count' => \App\Services\Localization::number($profile->experience_months)]) }}</p>
            <p class="text-sm">{{ $profile->skills->pluck('name')->join(', ') }}</p>
            <a class="text-sm underline text-indigo-700" href="{{ route('recruiter-candidates.show', [$company, $profile]) }}">{{ __('View profile') }}</a>
        </x-card>
    @empty
        <p>{{ __('No discoverable candidates match these filters.') }}</p>
    @endforelse
    {{ $profiles->links() }}
</x-layout>
