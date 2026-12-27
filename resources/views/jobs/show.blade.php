<x-layout>
    @include('discovery.errors')
    @if($job->company->verified_at)
        <p class="mb-2 text-sm font-medium text-green-700">{{ __('Company identity reviewed by platform') }}</p>
    @endif
    @if($job->skills->isNotEmpty())
        <p class="mb-3 text-sm">{{ __('Required skills:') }} {{ $job->skills->pluck('name')->join(', ') }}</p>
    @endif
    <x-breadcrumbs class="mb-4" :links="[__('Jobs') => route('jobs.index'), $job->title => '' ]" />
    <x-job-card :$job >
        <p class="text-sm text-slate-500 mb-4">
            {!! nl2br(e($job->description)) !!}
        </p>

        @can("apply", $job)
            <x-link-button :href="route('job.application.create', $job)">
                {{ __('Apply') }}
            </x-link-button>
        @elseif(!auth()->check())
            <x-link-button :href="route('login')">{{ __('Log in to apply') }}</x-link-button>
        @elseif(!auth()->user()->hasVerifiedEmail())
            <a href="{{ route('verification.notice') }}" class="text-indigo-600 underline">{{ __('Verify your email to apply') }}</a>
        @else 
            <div class="pt-1 text-center text-sm font-medium text-slate-500 border-t border-t-slate-500 border-dotted">
                {{ __('You already applied for this job.') }}
            </div>
        @endcan

        @auth
            @if(auth()->user()->hasVerifiedEmail())
                <form class="mt-3" method="POST" action="{{ $isSaved ? route('saved-jobs.destroy', $job->id) : route('saved-jobs.store', $job) }}">
                    @csrf
                    @if($isSaved) @method('DELETE') @endif
                    <x-button>{{ $isSaved ? __('Remove saved job') : __('Save job') }}</x-button>
                </form>
                <details class="mt-4">
                    <summary class="cursor-pointer text-sm underline">{{ __('Report this job') }}</summary>
                    <form method="POST" action="{{ route('jobs.report', $job) }}" class="mt-2 space-y-2">
                        @csrf
                        <label class="block text-sm">{{ __('Reason') }}
                            <select name="reason" required class="block rounded border-slate-300">
                                @foreach(\App\Models\JobReport::REASONS as $reason)
                                    <option value="{{ $reason }}">{{ __(ucfirst($reason)) }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="block text-sm">{{ __('Additional details (optional)') }}
                            <textarea name="details" maxlength="1000" class="block w-full rounded border-slate-300"></textarea>
                        </label>
                        <x-button>{{ __('Submit report') }}</x-button>
                    </form>
                </details>
            @endif
        @endauth
    </x-job-card>

    <x-card>
        <h2 class="mb-4 text-lg font-medium">
            {{ __('More jobs posted by') }} {{ $job->company->name }}
        </h2>
        <div class="text-sm text-slate-500">
            {{-- @foreach ( $job->employer->jobs as $employerJob ) --}} 
            @foreach ( $relatedJobs as $employerJob )
                <div class="mb-4 flex justify-between">
                    <div>
                        <div class="text-slate-700">
                            <a href="{{ route("jobs.show", $employerJob) }}">
                                {{ $employerJob->title }}
                            </a>
                        </div>
                        <div class="text-sm">
                            {{ \App\Services\Localization::relative($employerJob->created_at) }}
                        </div>
                    </div>
                    <div>{{ $employerJob->compensationLabel() }}</div>
                </div>
            @endforeach
        </div>
    </x-card>
</x-layout>