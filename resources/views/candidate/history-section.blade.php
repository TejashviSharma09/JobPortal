<x-card class="mb-4">
    <h2 class="mb-3 text-lg font-medium">{{ $heading }}</h2>
    @php($prefix = $kind . ':')
    @if(is_string(old('history_form')) && str_starts_with(old('history_form'), $prefix))
        @foreach($errors->all() as $message)
            <p class="text-sm text-red-600">{{ $message }}</p>
        @endforeach
    @endif
    @forelse($entries as $entry)
        <div class="mb-4 border-b border-slate-200 pb-4">
            @include('candidate.history-form', ['entry' => $entry])
            <form method="POST" action="{{ route('candidate-history.destroy', [$kind, $entry->id]) }}" class="mt-2">
                @csrf
                @method('DELETE')
                <x-button class="text-red-700">{{ __('Remove entry') }}</x-button>
            </form>
        </div>
    @empty
        <p class="mb-3 text-sm text-slate-600">{{ __('No entries yet.') }}</p>
    @endforelse
    @if($entries->count() < 20)
        <h3 class="mb-2 font-medium">{{ __('Add entry') }}</h3>
        @include('candidate.history-form', ['entry' => null])
    @else
        <p class="text-sm">{{ __('You have reached the limit of 20 entries.') }}</p>
    @endif
</x-card>
