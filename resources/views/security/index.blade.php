<x-layout>
    <x-card class="space-y-6">
        <h1 class="text-2xl font-bold">{{ __('Account security') }}</h1>
        <section class="space-y-3">
            <h2 class="text-lg font-semibold">{{ __('Two-factor authentication') }}</h2>
            @error('code') <p class="text-sm text-red-600">{{ $message }}</p> @enderror

            @if ($enabled)
                <p>{{ __('Two-factor authentication enabled.') }}</p>
                <p>{{ __('Unused recovery codes: :count', ['count' => $remaining]) }}</p>
                <form method="POST" action="{{ route('security.two-factor.recovery') }}" class="space-y-3">
                    @csrf
                    <label for="recovery-code">{{ __('Security code') }}</label>
                    <input id="recovery-code" name="code" type="text" maxlength="40" required autocomplete="one-time-code"
                        class="block w-full rounded border border-slate-400 p-2">
                    <x-button>{{ __('Replace recovery codes') }}</x-button>
                </form>
                <form method="POST" action="{{ route('security.two-factor.disable') }}" class="space-y-3">
                    @csrf
                    @method('DELETE')
                    <label for="disable-code">{{ __('Security code') }}</label>
                    <input id="disable-code" name="code" type="text" maxlength="40" required autocomplete="one-time-code"
                        class="block w-full rounded border border-slate-400 p-2">
                    <x-button>{{ __('Disable two-factor authentication') }}</x-button>
                </form>
            @else
                <p>{{ __('Two-factor authentication is not enabled.') }}</p>
                @if ($setupKey)
                    <p>{{ __('Add this setup key manually to your authenticator app as a time-based account. Setup expires in ten minutes.') }}</p>
                    <p><code class="block break-all rounded bg-slate-100 p-2">{{ $setupKey }}</code></p>
                    <form method="POST" action="{{ route('security.two-factor.confirm') }}" class="space-y-3">
                        @csrf
                        <label for="setup-code">{{ __('Security code') }}</label>
                        <input name="code" id="setup-code" maxlength="6" inputmode="numeric" autocomplete="one-time-code"
                            required class="block w-full rounded border border-slate-400 p-2">
                        <x-button>{{ __('Confirm setup') }}</x-button>
                    </form>
                @else
                    <form method="POST" action="{{ route('security.two-factor.setup') }}">
                        @csrf
                        <x-button>{{ __('Set up two-factor authentication') }}</x-button>
                    </form>
                @endif
            @endif
        </section>
        <section class="space-y-3 border-t pt-5">
            <h2 class="text-lg font-semibold">{{ __('Other sessions') }}</h2>
            <p>{{ __('Sign out other browsers and devices. This session stays active.') }}</p>
            <form method="POST" action="{{ route('security.sessions.revoke') }}" class="space-y-3">
                @csrf
                @method('DELETE')
                @if ($enabled)
                    <label for="session-code">{{ __('Security code') }}</label>
                    <input id="session-code" name="code" type="text" maxlength="40" required autocomplete="one-time-code"
                        class="block w-full rounded border border-slate-400 p-2">
                @endif
                <x-button>{{ __('Revoke other sessions') }}</x-button>
            </form>
        </section>
        @if (auth()->user()->hasVerifiedEmail())
            <a class="block text-indigo-600 hover:underline" href="{{ route('security.integrations') }}">{{ __('Account integrations') }}</a>
        @endif
        <a class="text-indigo-600 hover:underline" href="{{ route('profile.edit') }}">{{ __('My Profile') }}</a>
    </x-card>
</x-layout>
