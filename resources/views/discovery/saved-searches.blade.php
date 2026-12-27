<x-layout>
    <h1 class="mb-4 text-xl font-semibold">{{ __('Saved job searches') }}</h1>
    <p class="mb-3 text-sm">{{ __('Daily alerts count newly published matching jobs since the previous check. Open the search to see current results.') }}</p>
    @include('discovery.errors')
    @forelse($searches as $search)
        <x-card class="mb-3">
            <form method="POST" action="{{ route('saved-searches.update', $search->id) }}" class="space-y-2">
                @csrf
                @method('PATCH')
                <input type="hidden" name="revision" value="{{ $search->revision }}">
                <label class="block text-sm">{{ __('Name') }}
                    <input name="name" value="{{ $search->name }}" required maxlength="100" class="block w-full rounded border-slate-300">
                </label>
                <input type="hidden" name="alerts_enabled" value="0">
                <label class="block text-sm"><input type="checkbox" name="alerts_enabled" value="1" @checked($search->alerts_enabled)> {{ __('Daily alerts') }}</label>
                @if($search->last_match_count !== null)
                    <p class="text-sm">{{ __('Last check:') }} {{ trans_choice('recruitment.new_matching_jobs', $search->last_match_count, ['count' => \App\Services\Localization::number($search->last_match_count)]) }} ({{ \App\Services\Localization::dateTime($search->last_checked_at) }}).</p>
                @endif
                <x-button>{{ __('Update') }}</x-button>
                <a class="ml-2 text-sm underline text-indigo-700" href="{{ route('jobs.index', $search->filters) }}">{{ __('Run search') }}</a>
            </form>
            <form class="mt-3" method="POST" action="{{ route('saved-searches.destroy', $search->id) }}">
                @csrf
                @method('DELETE')
                <button class="text-sm text-red-700 underline">{{ __('Remove search') }}</button>
            </form>
        </x-card>
    @empty
        <p>{{ __('No saved searches.') }} <a class="underline" href="{{ route('jobs.index') }}">{{ __('Search for jobs') }}</a> {{ __('to save your filters.') }}</p>
    @endforelse
    {{ $searches->links() }}
</x-layout>
