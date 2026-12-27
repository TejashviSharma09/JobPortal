<x-layout>
    @include('platform-admin.nav')
    <h1 class="mb-4 text-xl font-semibold">Audit history</h1>
    <form method="GET" class="mb-3 flex flex-wrap gap-2">
        <input type="number" min="1" name="company_id" class="rounded border-slate-300" placeholder="Company ID" value="{{ is_scalar(request('company_id')) ? request('company_id') : '' }}">
        <select name="visibility" class="rounded border-slate-300">
            <option value="">All</option><option @selected(request('visibility') === 'company') value="company">Company</option><option @selected(request('visibility') === 'platform') value="platform">Platform</option>
        </select>
        <x-button>Filter</x-button>
    </form>
    @include('company.audit-entries')
</x-layout>
