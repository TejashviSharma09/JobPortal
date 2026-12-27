<x-layout>
    <h1 class="mb-4 text-xl font-semibold">My company invitations</h1>
    @error('invitation') <p class="mb-4 text-sm text-red-700">{{ $message }}</p> @enderror
    @forelse($invitations as $invitation)
        <x-card class="mb-3">
            <h2 class="font-medium">{{ $invitation->company->name }}</h2>
            <p class="text-sm">Role: {{ ucfirst($invitation->role->value) }}</p>
            <p class="text-sm text-slate-600">Expires {{ $invitation->expires_at->format('Y-m-d H:i') }} UTC</p>
            <form method="POST" action="{{ route('my-company-invitations.accept', $invitation) }}" class="mt-3">
                @csrf
                <x-button>Accept invitation</x-button>
            </form>
        </x-card>
    @empty
        <p>No pending invitations for your verified email.</p>
    @endforelse
    {{ $invitations->links() }}
    <a class="mt-4 inline-block text-sm text-indigo-700 underline" href="{{ route('recruiting-companies.index') }}">My recruiting companies</a>
</x-layout>
