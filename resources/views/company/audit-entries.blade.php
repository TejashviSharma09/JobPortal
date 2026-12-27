@forelse($entries as $entry)
    <x-card class="mb-2">
        <p class="font-semibold">{{ $entry->action }} · {{ $entry->subject_type }} #{{ $entry->subject_id }}</p>
        <p class="text-sm">{{ __('Company') }} {{ $entry->company_id ?? '—' }} {{ __('· Actor') }} {{ $entry->actor_id ?? __('system/operator') }} · {{ \App\Services\Localization::dateTime($entry->occurred_at) }}</p>
        @if($entry->metadata)
            <p class="text-sm whitespace-pre-wrap break-words">{{ json_encode($entry->metadata, JSON_UNESCAPED_UNICODE) }}</p>
        @endif
    </x-card>
@empty
    <p>{{ __('No recorded audit entries.') }}</p>
@endforelse
{{ $entries->links() }}
