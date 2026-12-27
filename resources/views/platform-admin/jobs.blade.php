<x-layout>
    @include('platform-admin.nav')
    <h1 class="mb-4 text-xl font-semibold">{{ __('Job moderation') }}</h1>
    <form method="GET" class="mb-4 flex flex-wrap gap-2">
        <input name="search" maxlength="100" placeholder="{{ __('Job title') }}" class="rounded border-slate-300" value="{{ is_string(request('search')) ? request('search') : '' }}">
        <select name="hold" class="rounded border-slate-300">
            <option value="">{{ __('All') }}</option>
            <option value="held" @selected(request('hold') === 'held')>{{ __('On hold') }}</option>
            <option value="clear" @selected(request('hold') === 'clear')>{{ __('Not held') }}</option>
        </select>
        <x-button>{{ __('Filter') }}</x-button>
    </form>
    @forelse($jobs as $job)
        <x-card class="mb-3">
            <h2 class="font-semibold">{{ $job->title }}</h2>
            <p class="text-sm">{{ $job->company?->name ?? __('Unresolved company') }} · {{ $job->status->label() }}{{ $job->trashed() ? ' · '.__('Archived') : '' }}{{ $job->moderation_blocked_at ? ' · '.__('Moderation hold') : '' }}</p>
            <a class="underline text-indigo-700" href="{{ route('platform-admin.job', $job) }}">{{ __('Review listing') }}</a>
        </x-card>
    @empty
        <p>{{ __('No matching jobs.') }}</p>
    @endforelse
    {{ $jobs->links() }}
</x-layout>
