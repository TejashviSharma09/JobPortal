<x-layout>
    <h1 class="my-12 text-center text-3xl font-medium">Verify your email</h1>
    <x-card class="p-8">
        <p>Open the verification link sent to <strong>{{ auth()->user()->email }}</strong>.
            Your email must be verified before using recruitment features.</p>
        <form action="{{ route('verification.send') }}" method="POST" class="mt-6">
            @csrf
            <x-button>Resend verification email</x-button>
        </form>
        <p class="mt-5 text-sm">
            Wrong address? <a class="text-indigo-600 underline" href="{{ route('profile.edit') }}">Update your profile</a>.
        </p>
    </x-card>
</x-layout>