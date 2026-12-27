<x-layout>
    <h1 class="my-12 text-center text-3xl font-medium">{{ __('Forgot password') }}</h1>
    <x-card class="p-8">
        <form method="POST" action="{{ route('password.email') }}" class="space-y-5">
            @csrf
            <x-label for="email" :required="true">{{ __('Email') }}</x-label>
            <x-text-input name="email" type="email" />
            <x-button class="w-full">{{ __('Send reset link') }}</x-button>
        </form>
        <p class="mt-5 text-sm"><a href="{{ route('auth.create') }}" class="text-indigo-600 underline">{{ __('Back to sign in') }}</a></p>
    </x-card>
</x-layout>