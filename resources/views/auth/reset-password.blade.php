<x-layout>
    <h1 class="my-12 text-center text-3xl font-medium">{{ __('Reset your password') }}</h1>
    <x-card class="p-8">
        <form method="POST" action="{{ route('password.update') }}" class="space-y-5">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            @error('token') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
            <div>
                <x-label for="email" :required="true">{{ __('Email') }}</x-label>
                <x-text-input name="email" type="email" :value="$email" />
            </div>
            <div>
                <x-label for="password" :required="true">{{ __('New password') }}</x-label>
                <x-text-input name="password" type="password" />
                <p class="mt-1 text-xs">{{ __('Use at least 12 characters (maximum 72 bytes).') }}</p>
            </div>
            <div>
                <x-label for="password_confirmation" :required="true">{{ __('Confirm password') }}</x-label>
                <x-text-input name="password_confirmation" type="password" />
            </div>
            <x-button class="w-full">{{ __('Reset password') }}</x-button>
        </form>
        <p class="mt-5 text-sm"><a href="{{ route('password.request') }}" class="text-indigo-600 underline">{{ __('Request a new link') }}</a></p>
    </x-card>
</x-layout>