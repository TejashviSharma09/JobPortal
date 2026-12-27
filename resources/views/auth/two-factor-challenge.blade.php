<x-layout>
    <x-card class="space-y-4">
        <h1 class="text-2xl font-bold">{{ __('Two-factor authentication') }}</h1>
        <p>{{ __('Enter your authenticator code or one of your unused recovery codes.') }}</p>
        <form action="{{ route('two-factor.verify') }}" method="POST" class="space-y-4">
            @csrf
            <label for="code" class="block">{{ __('Security code') }}</label>
            <input id="code" type="text" name="code" autocomplete="one-time-code" required maxlength="40"
                class="w-full rounded border border-slate-400 p-2">
            @error('code') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
            <x-button>{{ __('Verify') }}</x-button>
        </form>
        <a href="{{ route('auth.create') }}" class="text-indigo-600 hover:underline">{{ __('Sign in') }}</a>
    </x-card>
</x-layout>
