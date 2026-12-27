<x-layout>
    <h1 class="my-12 text-center text-3xl font-medium">{{ __('Create your account') }}</h1>
    <x-card class="p-8">
        <form method="POST" action="{{ route('register.store') }}" class="space-y-5">
            @csrf
            <div>
                <x-label for="name" :required="true">{{ __('Full name') }}</x-label>
                <x-text-input name="name" />
            </div>
            <div>
                <x-label for="email" :required="true">{{ __('Email') }}</x-label>
                <x-text-input name="email" type="email" />
            </div>
            <div>
                <x-label for="password" :required="true">{{ __('Password') }}</x-label>
                <x-text-input name="password" type="password" />
                <p class="mt-1 text-xs">{{ __('Use at least 12 characters (maximum 72 bytes).') }}</p>
            </div>
            <div>
                <x-label for="password_confirmation" :required="true">{{ __('Confirm password') }}</x-label>
                <x-text-input name="password_confirmation" type="password" />
            </div>
            <x-button class="w-full">{{ __('Register') }}</x-button>
        </form>
        @error('social') <p class="text-red-600">{{ $message }}</p> @enderror
        @foreach (\App\Http\Controllers\Auth\SocialController::PROVIDERS as $provider)
            @if (\App\Http\Controllers\Auth\SocialController::available($provider))
                <form method="POST" action="{{ route('social.signup.start', $provider) }}" class="mt-3">
                    @csrf
                    <x-button class="w-full">{{ __('Sign up with :provider', ['provider' => \App\Http\Controllers\Auth\SocialController::label($provider)]) }}</x-button>
                </form>
            @endif
        @endforeach
        <p class="mt-5 text-sm">{{ __('Already registered?') }} <a class="text-indigo-600 underline" href="{{ route('auth.create') }}">{{ __('Sign in') }}</a></p>
    </x-card>
</x-layout>