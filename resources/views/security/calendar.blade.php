<x-layout>
    <x-card class="space-y-4">
        <h1 class="text-2xl font-bold">{{ __('Google Calendar integration') }}</h1>
        <a href="{{ route('security.integrations') }}" class="text-indigo-600 hover:underline">{{ __('Account integrations') }}</a>
        @error('calendar') <p class="text-red-600">{{ $message }}</p> @enderror
        <p>{{ __('Synchronize opted-in interviews to your private calendar. No candidate details or invitations are sent.') }}</p>
        @if (!$enabled)
            <p>{{ __('Not configured') }}</p>
        @elseif (!$connected)
            <form method="POST" action="{{ route('security.calendar.connect') }}">
                @csrf
                <x-button>{{ __('Connect Google Calendar') }}</x-button>
            </form>
        @else
            <p>{{ __('Calendar connected.') }}</p>
        @endif
        @if ($hasConnection)
            <form method="POST" action="{{ route('security.calendar.disconnect') }}">
                @csrf
                @method('DELETE')
                <x-button>{{ __('Disconnect locally') }}</x-button>
            </form>
            <p class="text-sm text-slate-600">{{ __('Remove access and existing events separately in Google Calendar after disconnecting.') }}</p>
        @endif
        @if ($enabled && $connected)
            @forelse ($interviews as $interview)
                @php($sync = $syncs->get($interview->id))
                <div class="border-t pt-3 flex justify-between items-center gap-3">
                    <div>
                        <p>{{ __('Interview') }} #{{ $interview->id }} · {{ $interview->localStart() }}</p>
                        <p class="text-sm">{{ $interview->status->value }} · {{ $sync?->next_attempt_at ? __('Pending') : ($sync?->last_error ? __('Needs attention') : ($sync ? __('Synced') : __('Not synchronized'))) }}</p>
                    </div>
                    <form method="POST" action="{{ route('security.calendar.sync', $interview) }}">
                        @csrf
                        <x-button>{{ __('Sync calendar') }}</x-button>
                    </form>
                </div>
            @empty
                <p>{{ __('No eligible interviews.') }}</p>
            @endforelse
        @endif
    </x-card>
</x-layout>
