<x-layout>
    @include('platform-admin.nav')
    <h1 class="mb-4 text-2xl font-semibold">{{ __('Platform administration') }}</h1>
    <dl class="grid grid-cols-2 gap-4">
        <div class="rounded bg-white p-4">
            <dt>{{ __('Registered users') }}</dt>
            <dd class="text-2xl font-semibold">{{ \App\Services\Localization::number($userCount) }}</dd>
        </div>
        <div class="rounded bg-white p-4">
            <dt>{{ __('Companies') }}</dt>
            <dd class="text-2xl font-semibold">{{ \App\Services\Localization::number($companyCount) }}</dd>
        </div>
        <div class="rounded bg-white p-4"><dt>{{ __('Verified companies') }}</dt><dd class="text-2xl">{{ \App\Services\Localization::number($verifiedCompanies) }}</dd></div>
        <div class="rounded bg-white p-4"><dt>{{ __('Jobs on moderation hold') }}</dt><dd class="text-2xl">{{ \App\Services\Localization::number($heldJobs) }}</dd></div>
        <div class="rounded bg-white p-4"><dt>{{ __('Open reports') }}</dt><dd class="text-2xl">{{ \App\Services\Localization::number($openReports) }}</dd></div>
    </dl>
</x-layout>