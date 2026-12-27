<x-layout>
    <h1 class="my-16 text-center text-4xl font-medium text-slate-600">
        {{ __('Sign in to your account') }}
    </h1>
    <x-card class="py-8 px-16">
        <form action="{{ route("auth.store") }}" method="POST">
            @csrf 

            <div class="mb-8">
                <x-label for="email" :required="true" class="mb-2 block text-sm font-medium text-slate-900">{{ __('E-mail') }}</x-label>
                <x-text-input name="email" type="email" />
            </div>
            
            <div class="mb-8">
                <x-label for="password" :required="true" class="mb-2 block text-sm font-medium text-slate-900">{{ __('Password') }}</x-label>
                <x-text-input name="password" type="password" />
            </div>

            <div class="mb-8 flex justify-between text-sm font-medium">
                <div>
                    <div class="flex items-center space-x-2">
                        <input type="checkbox" class="rounded-sm border border-slate-400" name="remember" id="remember" value="1">
                        <label for="remember">{{ __('Remember me') }}</label>
                    </div>
                </div>
                <div>
                    <a href="{{ route('password.request') }}" class="text-indigo-600 hover:underline">
                        {{ __('Forget password?') }}
                    </a>
                </div>
            </div>

            <x-button class="w-full !bg-green-400">
                {{ __('Login') }}
            </x-button>

        </form>

        @error('social') <p class="text-red-600">{{ $message }}</p> @enderror
        @foreach (\App\Http\Controllers\Auth\SocialController::PROVIDERS as $provider)
            @if (\App\Http\Controllers\Auth\SocialController::available($provider))
                <form method="POST" action="{{ route('social.login', $provider) }}" class="mt-3">
                    @csrf
                    <x-button class="w-full">{{ __('Sign in with :provider', ['provider' => \App\Http\Controllers\Auth\SocialController::label($provider)]) }}</x-button>
                </form>
            @endif
        @endforeach
        <p class="mt-6 text-center text-sm">
            {{ __('New here?') }} <a class="text-indigo-600 hover:underline" href="{{ route('register') }}">{{ __('Create an account') }}</a>
        </p>
    </x-card>
</x-layout>