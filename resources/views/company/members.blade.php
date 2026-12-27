<x-layout>
    <a class="text-sm text-indigo-700 underline" href="{{ route('employer-job-post.index', ['company_id' => $company->id]) }}">Back to company jobs</a>
    <h1 class="my-4 text-xl font-semibold">{{ $company->name }} — Memberships</h1>
    <x-link-button :href="route('company-invitations.index', $company)">Manage invitations</x-link-button>

    @if($errors->any())
        <ul class="mb-4 list-disc pl-5 text-sm text-red-700">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif
    <x-card class="mb-4">
        <h2 class="mb-2 text-lg font-medium">Directly provision an approved recruiter</h2>
        <p class="mb-4 text-sm">Use the exact email of an existing verified account after confirming the person's identity and company authorization outside the platform. This activates access immediately; no invitation is sent.</p>
        <form method="POST" action="{{ route('company-members.store', $company) }}" class="space-y-3">
            @csrf
            <x-label for="email" :required="true">Account email</x-label>
            <x-text-input name="email" type="email" />
            <label for="role" class="block text-sm font-medium">Role</label>
            <select name="role" id="role" class="rounded border border-slate-300 bg-white p-2">
                @foreach($roles as $role)
                    <option value="{{ $role }}" @selected(old('role', 'recruiter') === $role)>{{ ucfirst($role) }}</option>
                @endforeach
            </select>
            <label class="flex gap-2 text-sm"><input type="checkbox" name="confirmed" value="1" required> I have verified this person and approved their access.</label>
            <x-button>Provision access</x-button>
        </form>
    </x-card>
    @foreach($members as $member)
        <x-card class="mb-3">
            <p class="font-medium">{{ $member->user->name }}</p>
            <p class="mb-2 break-all text-sm">{{ $member->user->email }} · {{ ucfirst($member->role->value) }} · {{ ucfirst($member->status->value) }}</p>
            @if((int) $member->user_id !== (int) auth()->id() && in_array($member->role->value, $roles, true))
                <form method="POST" action="{{ route('company-members.update', [$company, $member->id]) }}" class="flex flex-wrap items-end gap-2">
                    @csrf
                    @method('PATCH')
                    <label class="text-sm">Role
                        <select name="role" class="block rounded border border-slate-300 bg-white p-2">
                            @foreach($roles as $role)
                                <option value="{{ $role }}" @selected($member->role->value === $role)>{{ ucfirst($role) }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="text-sm">Status
                        <select name="status" class="block rounded border border-slate-300 bg-white p-2" required>
                            <option value="" disabled @selected($member->status->value === 'invited')>Choose status</option>
                            <option value="active" @selected($member->status->value === 'active')>Active</option>
                            <option value="suspended" @selected($member->status->value === 'suspended')>Suspended</option>
                        </select>
                    </label>
                    <x-button>Update</x-button>
                </form>
            @else
                <p class="text-sm text-slate-500">Protected membership</p>
            @endif
        </x-card>
    @endforeach
    {{ $members->links() }}
</x-layout>