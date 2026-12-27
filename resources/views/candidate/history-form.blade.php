@php
    $formKey = $kind . ':' . ($entry?->id ?? 'new');
    $fromOld = old('history_form') === $formKey;
@endphp
<form method="POST" class="space-y-2" action="{{ $entry ? route('candidate-history.update', [$kind, $entry->id]) : route('candidate-history.store', $kind) }}">
    @csrf
    @if($entry) @method('PATCH') @endif
    <input type="hidden" name="history_form" value="{{ $formKey }}">
    @foreach($fields as $name => $label)
        <label class="block text-sm">{{ $label }}
            <input class="block w-full rounded border border-slate-300 p-2" name="{{ $name }}" maxlength="255" required
                value="{{ $fromOld ? (is_scalar(old($name)) ? old($name) : '') : $entry?->{$name} }}">
        </label>
    @endforeach
    <div class="grid grid-cols-2 gap-2">
        <label class="block text-sm">{{ __('Start date') }}
            <input class="block w-full rounded border border-slate-300 p-2" type="date" name="started_on" required
                max="{{ now()->toDateString() }}" min="1900-01-01"
                value="{{ $fromOld ? (is_scalar(old('started_on')) ? old('started_on') : '') : $entry?->started_on?->format('Y-m-d') }}">
        </label>
        <label class="block text-sm">{{ __('End date (blank if ongoing)') }}
            <input class="block w-full rounded border border-slate-300 p-2" type="date" name="ended_on"
                max="{{ now()->toDateString() }}" min="1900-01-01"
                value="{{ $fromOld ? (is_scalar(old('ended_on')) ? old('ended_on') : '') : $entry?->ended_on?->format('Y-m-d') }}">
        </label>
    </div>
    <x-button>{{ $entry ? __('Save changes') : __('Add entry') }}</x-button>
</form>
