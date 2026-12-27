<x-layout>
    <h1 class="my-12 text-center text-3xl font-medium">{{ __('Verify your email') }}</h1>
    <x-card class="p-8">
        <p>{{ __('Open the verification link sent to') }} <strong>{{ auth()->user()->email }}</strong>{{ __('. Your email must be verified before using recruitment features.') }}</p>
        <form action="{{ route('verification.send') }}" method="POST" class="mt-6">
            @csrf
            <x-button>{{ __('Resend verification email') }}</x-button>
        </form>
        <p class="mt-5 text-sm">
            {{ __('Wrong address?') }} <a class="text-indigo-600 underline" href="{{ route('profile.edit') }}">{{ __('Update your profile') }}</a>.
        </p>
    </x-card>
</x-layout>