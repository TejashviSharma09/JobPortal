<x-layout>
    <a class="mb-4 inline-block text-sm underline" href="{{ $candidate ? route('my-job-applications.index') : route('job-applications.review', $application) }}">{{ __('Back to application') }}</a>
    <h1 class="mb-4 text-xl font-semibold">{{ __('Interviews — application #') }}{{ $application->id }}</h1>
    <p class="mb-4 text-sm">{{ __('Application status:') }} {{ $application->status->label() }}</p>
    @if($errors->any())
        <ul class="mb-4 list-disc pl-5 text-sm text-red-700">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif
    @if($canManage && in_array($application->status, [\App\Enums\ApplicationStatus::Shortlisted, \App\Enums\ApplicationStatus::InterviewScheduled], true))
        <x-card class="mb-4">
            <h2 class="mb-2 font-semibold">{{ $active ? __('Reschedule interview') : __('Schedule interview') }}</h2>
            <p class="mb-3 text-sm">{{ __('The scheduling recruiter is the interviewer. Availability checks JobPortal appointments only. For rescheduling, the original interviewer remains assigned.') }}</p>
            <form method="POST" action="{{ $active ? route('interviews.update', [$application, $active->id]) : route('interviews.store', $application) }}" class="space-y-3">
                @csrf
                @if($active)
                    @method('PATCH')
                    <input type="hidden" name="revision" value="{{ $active->revision }}">
                @endif
                @php
                    $reuse = !$errors->has('interview');
                    $values = [
                        'starts_at' => $active?->starts_at->setTimezone($active->timezone)->format('Y-m-d\TH:iP'),
                        'timezone' => $active?->timezone ?? 'UTC',
                        'duration' => $active ? (int) $active->starts_at->diffInMinutes($active->ends_at) : 30,
                        'location' => $active?->location,
                    ];
                @endphp
                <label class="block text-sm">{{ __('Start time (local time with UTC offset)') }}
                    <input class="block w-full rounded border p-2" name="starts_at" placeholder="2027-01-15T10:30+05:30" value="{{ is_string(old('starts_at')) && $reuse ? old('starts_at') : $values['starts_at'] }}" required>
                </label>
                <p class="text-xs text-slate-600">{{ __('Format: YYYY-MM-DDTHH:mm±HH:mm. Include the correct offset on the interview date, including daylight saving.') }}</p>
                <label class="block text-sm">{{ __('IANA timezone') }}
                    <input class="block w-full rounded border p-2" name="timezone" list="interview-timezones" value="{{ is_string(old('timezone')) && $reuse ? old('timezone') : $values['timezone'] }}" required>
                    <datalist id="interview-timezones">
                        @foreach(\DateTimeZone::listIdentifiers() as $timezone)
                            <option value="{{ $timezone }}"></option>
                        @endforeach
                    </datalist>
                </label>
                <label class="block text-sm">{{ __('Duration (minutes)') }}
                    <input class="block rounded border p-2" type="number" name="duration" min="15" max="180" value="{{ is_scalar(old('duration')) && $reuse ? old('duration') : $values['duration'] }}" required>
                </label>
                <label class="block text-sm">{{ __('Meeting address or link (shared with candidate)') }}
                    <input class="block w-full rounded border p-2" name="location" maxlength="500" value="{{ is_string(old('location')) && $reuse ? old('location') : $values['location'] }}" required>
                </label>
                <div class="flex flex-wrap gap-2">
                    <button type="submit" name="check_only" value="1" class="rounded border border-indigo-600 px-3 py-2 text-sm text-indigo-700">{{ __('Check availability') }}</button>
                    <x-button>{{ $active ? __('Reschedule') : __('Schedule') }}</x-button>
                </div>
            </form>
            @if($active)
                <form method="POST" action="{{ route('interviews.cancel', [$application, $active->id]) }}" class="mt-4 border-t pt-3 space-y-2">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="revision" value="{{ $active->revision }}">
                    <label class="block text-sm">{{ __('Cancellation reason (shared with candidate)') }}
                        <input name="reason" class="block w-full rounded border p-2" maxlength="500" required>
                    </label>
                    <x-button>{{ __('Cancel interview') }}</x-button>
                </form>
                @if((int) $active->interviewer_id === (int) auth()->id() && $active->ends_at->lte(now()))
                    <form method="POST" action="{{ route('interviews.complete', [$application, $active->id]) }}" class="mt-4 border-t pt-3 space-y-2">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="revision" value="{{ $active->revision }}">
                        <label class="block text-sm">{{ __('Interview rating (1–5)') }}
                            <input type="number" name="rating" min="1" max="5" class="block rounded border p-2" required>
                        </label>
                        <label class="block text-sm">{{ __('Private feedback') }}
                            <textarea name="feedback" maxlength="4000" rows="4" class="block w-full rounded border p-2" required></textarea>
                        </label>
                        <x-button>{{ __('Complete interview with feedback') }}</x-button>
                    </form>
                @endif
            @endif
        </x-card>
    @endif
    @forelse($interviews as $interview)
        <x-card class="mb-4">
            <p class="font-semibold">{{ $interview->status->label() }}</p>
            <p>{{ \App\Services\Localization::dateTime($interview->starts_at, $interview->timezone) }} — {{ \App\Services\Localization::dateTime($interview->ends_at, $interview->timezone) }}</p>
            <p class="text-sm">{{ $interview->timezone }}</p>
            @unless($interview->status === \App\Enums\InterviewStatus::Cancelled)
                <p class="mt-2 break-words whitespace-pre-line">{{ $interview->location }}</p>
            @endunless
            @if($interview->cancellation_reason)
                <p class="mt-2 text-sm">{{ $interview->cancellation_reason }}</p>
            @endif
            @if(!$candidate && $interview->feedback)
                <p class="mt-3 font-medium">{{ __('Internal feedback ·') }} {{ $interview->rating }}/5</p>
                <p class="whitespace-pre-line break-words">{{ $interview->feedback }}</p>
            @endif
        </x-card>
    @empty
        <p>{{ __('No interview appointments yet.') }}</p>
    @endforelse
    {{ $interviews->links() }}
</x-layout>
