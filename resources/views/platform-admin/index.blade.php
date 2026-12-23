<x-layout>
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
    </dl>
</x-layout>