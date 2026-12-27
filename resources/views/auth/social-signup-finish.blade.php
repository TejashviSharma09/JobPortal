<x-layout>
    <x-card class="space-y-5">
        <h1 class="text-2xl font-bold">{{ __('Complete your account') }}</h1>
        <p>{{ __('Email verified.') }} {{ $email }}</p>
        <form method="POST" action="{{ route('social.signup.store') }}" class="space-y-5">
            @csrf
            <input type="hidden" name="email" value="{{ $email }}">
            @error('email') <p class="text-red-600">{{ $message }}</p> @enderror
            <x-label for="name" :required="true">{{ __('Full name') }}</x-label>
            <x-text-input name="name" />
            <x-label for="password" :required="true">{{ __('Password') }}</x-label>
            <x-text-input name="password" type="password" />
            <p>{{ __('Set a local password for recovery and sensitive account changes.') }}</p>
            <x-label for="password_confirmation" :required="true">{{ __('Confirm password') }}</x-label>
            <x-text-input name="password_confirmation" type="password" />
            <x-button>{{ __('Register') }}</x-button>
        </form>
    </x-card>
</x-layout>
