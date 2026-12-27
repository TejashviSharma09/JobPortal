<x-layout>
    <x-card class="space-y-4">
        <h1 class="text-2xl font-bold">{{ __('Confirm your password') }}</h1>
        <p>{{ __('Confirm your password to manage account security.') }}</p>
        <form method="POST" action="{{ route('password.confirm.store') }}" class="space-y-4">
            @csrf
            <label for="password" class="block">{{ __('Password') }}</label>
            <input type="password" id="password" name="password" autocomplete="current-password" required
                class="w-full rounded border border-slate-400 p-2">
            @error('password') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
            <x-button>{{ __('Confirm password') }}</x-button>
        </form>
    </x-card>
</x-layout>
