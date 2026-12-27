<x-layout>
    @include('platform-admin.nav')
    <h1 class="mb-4 text-xl font-semibold">{{ __('Audit history') }}</h1>
    <form method="GET" class="mb-3 flex flex-wrap gap-2">
        <input type="number" min="1" name="company_id" class="rounded border-slate-300" placeholder="{{ __('Company ID') }}" value="{{ is_scalar(request('company_id')) ? request('company_id') : '' }}">
        <select name="visibility" class="rounded border-slate-300">
            <option value="">{{ __('All') }}</option><option @selected(request('visibility') === 'company') value="company">{{ __('Company') }}</option><option @selected(request('visibility') === 'platform') value="platform">{{ __('Platform') }}</option>
        </select>
        <x-button>{{ __('Filter') }}</x-button>
    </form>
    @include('company.audit-entries')
</x-layout>
