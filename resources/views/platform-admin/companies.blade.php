<x-layout>
    @include('platform-admin.nav')
    <h1 class="mb-4 text-xl font-semibold">{{ __('Company verification') }}</h1>
    <form method="GET" class="mb-4 flex flex-wrap gap-2">
        <input class="rounded border-slate-300" name="search" maxlength="100" placeholder="{{ __('Company name') }}" value="{{ is_string(request('search')) ? request('search') : '' }}">
        <select name="verification" class="rounded border-slate-300">
            <option value="">{{ __('All') }}</option>
            <option value="verified" @selected(request('verification') === 'verified')>{{ __('Verified') }}</option>
            <option value="unverified" @selected(request('verification') === 'unverified')>{{ __('Unverified') }}</option>
        </select>
        <x-button>{{ __('Filter') }}</x-button>
    </form>
    @forelse($companies as $company)
        <x-card class="mb-3">
            <h2 class="font-semibold">{{ $company->name }}</h2>
            <p class="break-all text-sm">{{ $company->website ?? __('No website') }}</p>
            <p class="text-sm">{{ $company->verified_at ? __('Verified') : __('Unverified') }}</p>
            <form method="POST" action="{{ route('platform-admin.verify', $company) }}" class="mt-2">
                @csrf @method('PATCH')
                <input type="hidden" name="revision" value="{{ $company->verification_revision }}">
                <input type="hidden" name="verified" value="{{ $company->verified_at ? 0 : 1 }}">
                <x-button>{{ $company->verified_at ? __('Revoke verification') : __('Mark verified after review') }}</x-button>
            </form>
            @if($company->verified_at)
                <form method="POST" action="{{ route('platform-admin.google-place', $company) }}" class="mt-4 space-y-2 border-t pt-3">
                    @csrf @method('PATCH')
                    <label class="block text-sm">{{ __('Verified Google place ID') }}
                        <input name="place_id" class="block w-full rounded border p-2" maxlength="255" value="{{ $company->google_place_id }}">
                    </label>
                    <x-button>{{ __('Save Google listing') }}</x-button>
                </form>
            @endif
        </x-card>
    @empty
        <p>{{ __('No matching companies.') }}</p>
    @endforelse
    {{ $companies->links() }}
</x-layout>
