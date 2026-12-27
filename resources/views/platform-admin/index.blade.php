<x-layout>
    @include('platform-admin.nav')
    <h1 class="mb-4 text-2xl font-semibold">Platform administration</h1>
    <dl class="grid grid-cols-2 gap-4">
        <div class="rounded bg-white p-4">
            <dt>Registered users</dt>
            <dd class="text-2xl font-semibold">{{ $userCount }}</dd>
        </div>
        <div class="rounded bg-white p-4">
            <dt>Companies</dt>
            <dd class="text-2xl font-semibold">{{ $companyCount }}</dd>
        </div>
        <div class="rounded bg-white p-4"><dt>Verified companies</dt><dd class="text-2xl">{{ $verifiedCompanies }}</dd></div>
        <div class="rounded bg-white p-4"><dt>Jobs on moderation hold</dt><dd class="text-2xl">{{ $heldJobs }}</dd></div>
        <div class="rounded bg-white p-4"><dt>Open reports</dt><dd class="text-2xl">{{ $openReports }}</dd></div>
    </dl>
</x-layout>