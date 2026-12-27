<x-layout>
    <x-card class="space-y-4">
        <h1 class="text-2xl font-bold">{{ __('Personal API token') }}</h1>
        <p>{{ __('Copy this token now. It will not be displayed again.') }}</p>
        <code class="block break-all rounded bg-slate-100 p-3">{{ $token }}</code>
        <a href="{{ route('security.integrations') }}">{{ __('Account integrations') }}</a>
    </x-card>
</x-layout>
