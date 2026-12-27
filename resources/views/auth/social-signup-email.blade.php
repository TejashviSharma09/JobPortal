<x-layout>
    <x-card class="space-y-5">
        <h1 class="text-2xl font-bold">{{ __('Complete signup with :provider', ['provider' => $provider]) }}</h1>
        <p>{{ __('Verify your own email before creating your account. Open the verification link in this same browser.') }}</p>
        @if (session('success')) <p class="text-green-700">{{ session('success') }}</p> @endif
        <form method="POST" action="{{ route('social.signup.send') }}" class="space-y-4">
            @csrf
            <x-label for="email" :required="true">{{ __('Email') }}</x-label>
            <x-text-input name="email" type="email" />
            <x-button>{{ __('Send verification link') }}</x-button>
        </form>
        <a href="{{ route('register') }}">{{ __('Create an account') }}</a>
    </x-card>
</x-layout>
