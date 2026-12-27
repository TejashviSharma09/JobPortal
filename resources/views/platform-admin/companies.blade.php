<x-layout>
    @include('platform-admin.nav')
    <h1 class="mb-4 text-xl font-semibold">Company verification</h1>
    <form method="GET" class="mb-4 flex flex-wrap gap-2">
        <input class="rounded border-slate-300" name="search" maxlength="100" placeholder="Company name" value="{{ is_string(request('search')) ? request('search') : '' }}">
        <select name="verification" class="rounded border-slate-300">
            <option value="">All</option>
            <option value="verified" @selected(request('verification') === 'verified')>Verified</option>
            <option value="unverified" @selected(request('verification') === 'unverified')>Unverified</option>
        </select>
        <x-button>Filter</x-button>
    </form>
    @forelse($companies as $company)
        <x-card class="mb-3">
            <h2 class="font-semibold">{{ $company->name }}</h2>
            <p class="break-all text-sm">{{ $company->website ?? 'No website' }}</p>
            <p class="text-sm">{{ $company->verified_at ? 'Verified' : 'Unverified' }}</p>
            <form method="POST" action="{{ route('platform-admin.verify', $company) }}" class="mt-2">
                @csrf @method('PATCH')
                <input type="hidden" name="revision" value="{{ $company->verification_revision }}">
                <input type="hidden" name="verified" value="{{ $company->verified_at ? 0 : 1 }}">
                <x-button>{{ $company->verified_at ? 'Revoke verification' : 'Mark verified after review' }}</x-button>
            </form>
        </x-card>
    @empty
        <p>No matching companies.</p>
    @endforelse
    {{ $companies->links() }}
</x-layout>
