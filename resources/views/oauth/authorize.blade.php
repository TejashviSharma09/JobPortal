<x-layout>
    <x-card class="space-y-4">
        <h1 class="text-2xl font-bold">{{ __('Authorize recruitment integration') }}</h1>
        <p>{{ $client->name }}</p>
        <p>{{ __('This client requests access to read your authorized companies’ job listings.') }}</p>
        <ul class="list-disc pl-6">
            @foreach ($scopes as $scope)
                <li>{{ $scope->description }}</li>
            @endforeach
        </ul>
        <form method="POST" action="{{ route('passport.authorizations.approve') }}">
            @csrf
            <input type="hidden" name="auth_token" value="{{ $authToken }}">
            <x-button>{{ __('Authorize') }}</x-button>
        </form>
        <form method="POST" action="{{ route('passport.authorizations.deny') }}">
            @csrf
            @method('DELETE')
            <input type="hidden" name="auth_token" value="{{ $authToken }}">
            <x-button>{{ __('Deny access') }}</x-button>
        </form>
    </x-card>
</x-layout>
