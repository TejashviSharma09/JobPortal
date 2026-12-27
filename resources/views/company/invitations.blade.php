<x-layout>
    <a class="text-sm text-indigo-700 underline" href="{{ route('company-members.index', $company) }}">{{ __('Back to members') }}</a>
    <h1 class="my-4 text-xl font-semibold">{{ $company->name }} {{ __('— Invitations') }}</h1>
    @if($errors->any())
        <ul class="mb-4 list-disc pl-5 text-sm text-red-700">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    <x-card class="mb-4">
        <h2 class="mb-2 text-lg font-medium">{{ __('Invite a team member') }}</h2>
        <p class="mb-3 text-sm">{{ __('They must sign in with the exact invited, verified email and accept within seven days. No access is granted before acceptance.') }}</p>
        <form method="POST" action="{{ route('company-invitations.store', $company) }}" class="space-y-3">
            @csrf
            <x-label for="email" :required="true">{{ __('Email address') }}</x-label>
            <x-text-input name="email" type="email" />
            <label for="role" class="block text-sm font-medium">{{ __('Role') }}</label>
            <select name="role" id="role" class="rounded border border-slate-300 bg-white p-2">
                @foreach($roles as $role)
                    <option value="{{ $role }}" @selected(old('role', 'recruiter') === $role)>{{ __(ucfirst($role)) }}</option>
                @endforeach
            </select>
            <x-button>{{ __('Send invitation') }}</x-button>
        </form>
    </x-card>

    @forelse($invitations as $invitation)
        <x-card class="mb-3">
            <p class="break-all font-medium">{{ $invitation->email }}</p>
            <p class="text-sm">{{ $invitation->role->label() }} · {{ $invitation->statusLabel() }}</p>
            <p class="text-sm text-slate-600">{{ __('Expires') }} {{ \App\Services\Localization::dateTime($invitation->expires_at) }}</p>
            <p class="text-sm text-slate-600">{{ $invitation->mail_sent_at ? __('Email sent') : __('Email not yet confirmed sent') }}</p>
            @if($invitation->isPending() && in_array($invitation->role->value, $roles, true))
                <form method="POST" action="{{ route('company-invitations.destroy', [$company, $invitation->id]) }}" class="mt-2">
                    @csrf
                    @method('DELETE')
                    <x-button>{{ __('Revoke') }}</x-button>
                </form>
            @endif
        </x-card>
    @empty
        <p>{{ __('No invitations yet.') }}</p>
    @endforelse
    {{ $invitations->links() }}
</x-layout>
