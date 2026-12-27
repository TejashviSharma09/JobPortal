<x-layout>
    <h1 class="mb-4 text-xl font-semibold">{{ __('My interviews') }}</h1>
    <p class="mb-4 text-sm">{{ __('Appointments you are attending or interviewing for. Times are shown in the appointment timezone.') }}</p>
    @forelse($interviews as $interview)
        <x-card class="mb-3">
            <p class="font-semibold">{{ \App\Services\Localization::dateTime($interview->starts_at, $interview->timezone) }} — {{ \App\Services\Localization::dateTime($interview->ends_at, $interview->timezone) }}</p>
            <p class="text-sm">{{ $interview->timezone }} · {{ (int) $interview->candidate_id === (int) auth()->id() ? __('Candidate') : __('Interviewer') }}</p>
            @if(in_array($keys[$interview->id], $received, true) && $interview->starts_at->isFuture())
                <p class="mt-2 text-sm font-medium text-amber-800">{{ __('Reminder: upcoming interview') }}</p>
            @endif
            <a class="text-sm underline text-indigo-700" href="{{ route('interviews.show', $interview->job_application_id) }}">{{ __('Open interview details') }}</a>
        </x-card>
    @empty
        <p>{{ __('No scheduled interviews.') }}</p>
    @endforelse
    {{ $interviews->links() }}
</x-layout>
