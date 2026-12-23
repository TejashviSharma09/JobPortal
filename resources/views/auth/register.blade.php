<x-layout>
    <h1 class="my-12 text-center text-3xl font-medium">Create your account</h1>
    <x-card class="p-8">
        <form method="POST" action="{{ route('register.store') }}" class="space-y-5">
            @csrf
            <div>
                <x-label for="name" :required="true">Full name</x-label>
                <x-text-input name="name" />
            </div>
            <div>
                <x-label for="email" :required="true">Email</x-label>
                <x-text-input name="email" type="email" />
            </div>
            <div>
                <x-label for="password" :required="true">Password</x-label>
                <x-text-input name="password" type="password" />
                <p class="mt-1 text-xs">Use at least 12 characters (maximum 72 bytes).</p>
            </div>
            <div>
                <x-label for="password_confirmation" :required="true">Confirm password</x-label>
                <x-text-input name="password_confirmation" type="password" />
            </div>
            <x-button class="w-full">Register</x-button>
        </form>
        <p class="mt-5 text-sm">Already registered? <a class="text-indigo-600 underline" href="{{ route('auth.create') }}">Sign in</a></p>
    </x-card>
</x-layout>