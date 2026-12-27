<x-layout>
    <x-card class="space-y-6">
        <h1 class="text-2xl font-bold">{{ __('Account integrations') }}</h1>
        @error('social') <p class="text-red-600">{{ $message }}</p> @enderror
        <section class="space-y-3">
            <h2 class="font-semibold text-lg">{{ __('Linked accounts') }}</h2>
            @foreach ($providers as $provider)
                <div class="flex items-center justify-between gap-3">
                    <span>{{ \App\Http\Controllers\Auth\SocialController::label($provider) }}</span>
                    @if (in_array($provider, $linked, true))
                        <form method="POST" action="{{ route('security.social.unlink', $provider) }}">
                            @csrf
                            @method('DELETE')
                            <x-button>{{ __('Unlink') }}</x-button>
                        </form>
                    @elseif (\App\Http\Controllers\Auth\SocialController::available($provider))
                        <form method="POST" action="{{ route('security.social.link', $provider) }}">
                            @csrf
                            <x-button>{{ __('Link account') }}</x-button>
                        </form>
                    @else
                        <span class="text-sm text-slate-500">{{ __('Not configured') }}</span>
                    @endif
                </div>
            @endforeach
        </section>
        <section class="space-y-3 border-t pt-4">
            <h2 class="font-semibold text-lg">{{ __('Personal API tokens') }}</h2>
            <form method="POST" action="{{ route('security.tokens.store') }}" class="space-y-3">
                @csrf
                <label for="token-name" class="block">{{ __('Token name') }}</label>
                <input id="token-name" name="name" required maxlength="80" class="w-full border rounded p-2">
                @foreach ($abilities as $ability)
                    <label class="block"><input type="checkbox" name="abilities[]" value="{{ $ability }}"> {{ $ability }}</label>
                @endforeach
                <label for="token-days" class="block">{{ __('Validity in days') }}</label>
                <input id="token-days" name="days" type="number" min="1" max="30" value="7" required class="border rounded p-2">
                @foreach ($errors->all() as $error)
                    <p class="text-sm text-red-600">{{ $error }}</p>
                @endforeach
                <x-button>{{ __('Create token') }}</x-button>
            </form>
            @foreach ($tokens as $token)
                <div class="flex items-center justify-between border-t pt-2 gap-3">
                    <div>
                        <p>{{ $token->name }}</p>
                        <p class="text-sm">{{ implode(', ', $token->abilities ?? []) }} · {{ $token->expires_at?->toDateString() }}</p>
                    </div>
                    <form method="POST" action="{{ route('security.tokens.destroy', $token->id) }}">
                        @csrf
                        @method('DELETE')
                        <x-button>{{ __('Revoke') }}</x-button>
                    </form>
                </div>
            @endforeach
        </section>
        <section class="space-y-3 border-t pt-4">
            <h2 class="font-semibold text-lg">{{ __('Partner OAuth grants') }}</h2>
            @forelse ($partners as $partner)
                <form method="POST" action="{{ route('security.partner.revoke', $partner->id) }}" class="flex justify-between items-center">
                    @csrf
                    @method('DELETE')
                    <span>{{ $partner->name }}</span>
                    <x-button>{{ __('Revoke') }}</x-button>
                </form>
            @empty
                <p>{{ __('No active partner grants.') }}</p>
            @endforelse
        </section>
        <a href="{{ route('security.calendar.index') }}" class="block text-indigo-600 hover:underline">{{ __('Google Calendar integration') }}</a>
        <a href="{{ route('security.api-demo') }}" class="text-indigo-600 hover:underline">{{ __('Test first-party API') }}</a>
    </x-card>
</x-layout>
