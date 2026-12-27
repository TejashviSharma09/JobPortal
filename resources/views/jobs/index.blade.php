<x-layout>
    <div data-realtime="catalogue" hidden role="status" class="mb-3 rounded bg-blue-100 p-3 text-sm">New catalogue activity. <a href="" class="underline">Refresh results</a></div>
    <x-breadcrumbs class="mb-4" :links="['Jobs' => route('jobs.index') ]" />
    <x-card class="mb-4 text-sm">
        @include('discovery.errors')
        <form action="{{ route('jobs.index') }}" method="GET" class="space-y-3">
            <label class="block font-semibold">Search
                <input class="block w-full rounded border-slate-300" name="search" value="{{ $filters['search'] ?? '' }}" maxlength="200" placeholder="Title, description or company">
            </label>
            <div class="grid grid-cols-2 gap-3">
                @foreach(['experience' => \App\Enums\ExperienceLevel::cases(), 'work_arrangement' => \App\Enums\WorkArrangement::cases(), 'employment_type' => \App\Enums\EmploymentType::cases()] as $field => $options)
                    <label>{{ ucfirst(str_replace('_', ' ', $field)) }}
                        <select name="{{ $field }}" class="block w-full rounded border-slate-300">
                            <option value="">Any</option>
                            @foreach($options as $option)
                                <option value="{{ $option->value }}" @selected(($filters[$field] ?? null) === $option->value)>{{ ucfirst(str_replace('_', ' ', $option->value)) }}</option>
                            @endforeach
                        </select>
                    </label>
                @endforeach
                <label>Category
                    <select name="category" class="block w-full rounded border-slate-300">
                        <option value="">Any</option>
                        @foreach(\App\Models\Job::$categories as $category)
                            <option @selected(($filters['category'] ?? null) === $category)>{{ $category }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
            <label class="block">Location text
                <input name="location" maxlength="100" class="block w-full rounded border-slate-300" value="{{ $filters['location'] ?? '' }}" placeholder="City, region or country">
            </label>
            @include('discovery.location-skills')
            <fieldset class="rounded border border-slate-300 p-3 space-y-2">
                <legend class="font-medium">Structured salary range</legend>
                <div class="grid grid-cols-2 gap-3">
                    <label>From
                        <input type="number" step="0.01" min="0" name="salary_from" value="{{ $filters['salary_from'] ?? '' }}" class="block w-full rounded border-slate-300">
                    </label>
                    <label>To
                        <input type="number" step="0.01" min="0" name="salary_to" value="{{ $filters['salary_to'] ?? '' }}" class="block w-full rounded border-slate-300">
                    </label>
                    <label>Currency (e.g. INR)
                        <input name="currency" maxlength="3" value="{{ $filters['currency'] ?? '' }}" class="block w-full rounded border-slate-300">
                    </label>
                    <label>Pay period
                        <select name="salary_period" class="block w-full rounded border-slate-300">
                            <option value="">Any</option>
                            @foreach(\App\Enums\SalaryPeriod::cases() as $period)
                                <option value="{{ $period->value }}" @selected(($filters['salary_period'] ?? null) === $period->value)>{{ ucfirst($period->value) }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
                <p class="text-xs">Specify currency and period together. Ranges overlap; no currency or pay-period conversion.</p>
            </fieldset>
            <fieldset class="rounded border border-slate-300 p-3">
                <legend class="font-medium">Legacy salary (units unspecified)</legend>
                <p class="mb-2 text-xs">Use only if the structured salary fields above are blank.</p>
                <div class="grid grid-cols-2 gap-3">
                    <input type="number" name="min_salary" min="0" aria-label="Legacy minimum" placeholder="From" value="{{ $filters['min_salary'] ?? '' }}" class="rounded border-slate-300">
                    <input type="number" name="max_salary" min="0" aria-label="Legacy maximum" placeholder="To" value="{{ $filters['max_salary'] ?? '' }}" class="rounded border-slate-300">
                </div>
            </fieldset>
            <x-button>Search jobs</x-button>
            <a class="underline" href="{{ route('jobs.index') }}">Clear filters</a>
        </form>
    </x-card>
    @auth
        @if(auth()->user()->hasVerifiedEmail() && $filters)
            <x-card class="mb-4">
                <form action="{{ route('saved-searches.store') }}" method="POST" class="space-y-2">
                    @csrf
                    @foreach($filters as $field => $value)
                        @if(is_array($value))
                            @foreach($value as $entry)
                                <input type="hidden" name="{{ $field }}[]" value="{{ $entry }}">
                            @endforeach
                        @else
                            <input type="hidden" name="{{ $field }}" value="{{ $value }}">
                        @endif
                    @endforeach
                    <label class="block text-sm">Save current filters
                        <input name="name" required maxlength="100" class="block w-full rounded border-slate-300" placeholder="Search name">
                    </label>
                    <label class="block text-sm"><input type="checkbox" name="alerts_enabled" value="1"> Daily job alerts</label>
                    <x-button>Save search</x-button>
                </form>
            </x-card>
        @endif
    @endauth
    @forelse($jobs as $job)
        <x-job-card class="mb-4" :$job>
            <x-link-button :href="route('jobs.show', $job)">Show</x-link-button>
        </x-job-card>
    @empty
        <p>No jobs match these filters.</p>
    @endforelse
    {{ $jobs->links() }}
</x-layout>
