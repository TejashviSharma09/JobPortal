<x-layout>
    <h1 class="mb-4 text-xl font-semibold">{{ __('Select a recruiting company') }}</h1>
    @forelse($companies as $company)
        <x-card class="mb-4">
            <div class="flex items-center justify-between">
                <span>{{ $company->name }}</span>
                <div class="flex flex-wrap gap-2">
                    <x-link-button :href="route('recruiter-dashboard.show', $company)">{{ __('Dashboard') }}</x-link-button>
                    <x-link-button :href="route('employer-job-post.index', ['company_id' => $company->id])">{{ __('Manage jobs') }}</x-link-button>
                </div>
            </div>
        </x-card>
    @empty
        <p>{{ __('No active recruiting companies. Contact an administrator if your existing company is missing.') }}</p>
    @endforelse
    {{ $companies->links() }}
    <a class="mb-4 block text-indigo-700 underline" href="{{ route('my-company-invitations.index') }}">{{ __('My company invitations') }}</a>
    <x-link-button :href="route('employer.create')">{{ __('Create a new company') }}</x-link-button>
</x-layout>