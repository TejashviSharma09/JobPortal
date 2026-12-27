<x-layout>
    <x-card class="space-y-4">
        <h1 class="text-2xl font-bold">{{ __('Recovery codes') }}</h1>
        <p>{{ __('Store these codes somewhere safe. Each works once and will not be displayed again.') }}</p>
        <ul class="space-y-2 break-all rounded bg-slate-100 p-4 font-mono text-sm">
            @foreach ($codes as $code)
                <li>{{ $code }}</li>
            @endforeach
        </ul>
        <a class="text-indigo-600 hover:underline" href="{{ route('security.index') }}">{{ __('Account security') }}</a>
    </x-card>
</x-layout>
