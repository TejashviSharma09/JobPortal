<x-layout>
    @include('platform-admin.nav')
    <h1 class="mb-4 text-xl font-semibold">Job moderation</h1>
    <form method="GET" class="mb-4 flex flex-wrap gap-2">
        <input name="search" maxlength="100" placeholder="Job title" class="rounded border-slate-300" value="{{ is_string(request('search')) ? request('search') : '' }}">
        <select name="hold" class="rounded border-slate-300">
            <option value="">All</option>
            <option value="held" @selected(request('hold') === 'held')>On hold</option>
            <option value="clear" @selected(request('hold') === 'clear')>Not held</option>
        </select>
        <x-button>Filter</x-button>
    </form>
    @forelse($jobs as $job)
        <x-card class="mb-3">
            <h2 class="font-semibold">{{ $job->title }}</h2>
            <p class="text-sm">{{ $job->company?->name ?? 'Unresolved company' }} · {{ $job->status->label() }}{{ $job->trashed() ? ' · Archived' : '' }}{{ $job->moderation_blocked_at ? ' · Moderation hold' : '' }}</p>
            <a class="underline text-indigo-700" href="{{ route('platform-admin.job', $job) }}">Review listing</a>
        </x-card>
    @empty
        <p>No matching jobs.</p>
    @endforelse
    {{ $jobs->links() }}
</x-layout>
