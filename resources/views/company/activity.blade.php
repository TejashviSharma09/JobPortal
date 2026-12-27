<x-layout>
    <a class="underline" href="{{ route('recruiter-dashboard.show', $company) }}">Back to dashboard</a>
    <h1 class="my-4 text-xl font-semibold">{{ $company->name }} — Activity history</h1>
    <h2 class="mb-2 font-semibold">Company audit trail</h2>
    @include('company.audit-entries')
    <h2 class="my-4 font-semibold">Application transitions</h2>
    @forelse($applications as $entry)
        <p class="mb-2 text-sm">Application #{{ $entry->job_application_id }} · {{ $entry->from_status?->label() ?? 'New' }} → {{ $entry->to_status->label() }} · Actor #{{ $entry->actor_id ?? 'system' }} · {{ $entry->occurred_at }} UTC</p>
    @empty
        <p>No application transitions.</p>
    @endforelse
    {{ $applications->links() }}
    <h2 class="my-4 font-semibold">Interview history</h2>
    @forelse($interviews as $entry)
        <p class="mb-2 text-sm">Interview #{{ $entry->interview_id }} · {{ $entry->action }} · Revision {{ $entry->revision }} · Actor #{{ $entry->actor_id ?? 'system' }} · {{ $entry->occurred_at }} UTC</p>
    @empty
        <p>No interview activity.</p>
    @endforelse
    {{ $interviews->links() }}
</x-layout>
