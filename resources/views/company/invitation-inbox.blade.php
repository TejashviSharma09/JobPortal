<x-layout>
    <h1 class="mb-4 text-xl font-semibold">{{ __('My company invitations') }}</h1>
    @error('invitation') <p class="mb-4 text-sm text-red-700">{{ $message }}</p> @enderror
    @forelse($invitations as $invitation)
        <x-card class="mb-3">
            <h2 class="font-medium">{{ $invitation->company->name }}</h2>
            <p class="text-sm">{{ __('Role:') }} {{ $invitation->role->label() }}</p>
            <p class="text-sm text-slate-600">{{ __('Expires') }} {{ \App\Services\Localization::dateTime($invitation->expires_at) }}</p>
            <form method="POST" action="{{ route('my-company-invitations.accept', $invitation) }}" class="mt-3">
                @csrf
                <x-button>{{ __('Accept invitation') }}</x-button>
            </form>
        </x-card>
    @empty
        <p>{{ __('No pending invitations for your verified email.') }}</p>
    @endforelse
    {{ $invitations->links() }}
    <a class="mt-4 inline-block text-sm text-indigo-700 underline" href="{{ route('recruiting-companies.index') }}">{{ __('My recruiting companies') }}</a>
</x-layout>
