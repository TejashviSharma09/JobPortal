<x-layout>
    <a class="underline" href="{{ route('recruiter-dashboard.show', $company) }}">{{ __('Back to dashboard') }}</a>
    <h1 class="my-4 text-xl font-semibold">{{ $company->name }} {{ __('— Activity history') }}</h1>
    <h2 class="mb-2 font-semibold">{{ __('Company audit trail') }}</h2>
    @include('company.audit-entries')
    <h2 class="my-4 font-semibold">{{ __('Application transitions') }}</h2>
    @forelse($applications as $entry)
        <p class="mb-2 text-sm">{{ __('Application #') }}{{ $entry->job_application_id }} · {{ $entry->from_status?->label() ?? __('New') }} → {{ $entry->to_status->label() }} {{ __('· Actor #') }}{{ $entry->actor_id ?? __('system') }} · {{ \App\Services\Localization::dateTime($entry->occurred_at) }}</p>
    @empty
        <p>{{ __('No application transitions.') }}</p>
    @endforelse
    {{ $applications->links() }}
    <h2 class="my-4 font-semibold">{{ __('Interview history') }}</h2>
    @forelse($interviews as $entry)
        <p class="mb-2 text-sm">{{ __('Interview #') }}{{ $entry->interview_id }} · {{ $entry->action }} {{ __('· Revision') }} {{ $entry->revision }} {{ __('· Actor #') }}{{ $entry->actor_id ?? __('system') }} · {{ \App\Services\Localization::dateTime($entry->occurred_at) }}</p>
    @empty
        <p>{{ __('No interview activity.') }}</p>
    @endforelse
    {{ $interviews->links() }}
</x-layout>
