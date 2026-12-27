@forelse($entries as $entry)
    <x-card class="mb-2">
        <p class="font-semibold">{{ $entry->action }} · {{ $entry->subject_type }} #{{ $entry->subject_id }}</p>
        <p class="text-sm">Company {{ $entry->company_id ?? '—' }} · Actor {{ $entry->actor_id ?? 'system/operator' }} · {{ $entry->occurred_at->format('Y-m-d H:i:s') }} UTC</p>
        @if($entry->metadata)
            <p class="text-sm whitespace-pre-wrap break-words">{{ json_encode($entry->metadata, JSON_UNESCAPED_UNICODE) }}</p>
        @endif
    </x-card>
@empty
    <p>No recorded audit entries.</p>
@endforelse
{{ $entries->links() }}
