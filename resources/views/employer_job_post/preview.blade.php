<x-layout>
    <x-breadcrumbs class="mb-4" :links="[__('Company jobs') => route('employer-job-post.index', ['company_id' => $job->company_id]), __('Job preview') => '#']" />
    <h1 class="mb-4 text-xl font-semibold">{{ __('Private job preview') }}</h1>
    @if($errors->any())
        <ul class="mb-4 list-disc pl-5 text-sm text-red-700">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif
    <x-job-card :$job>
        <p class="mb-3 font-medium">{{ $job->effectiveStatus()->label() }}{{ $job->trashed() ? ' · '.__('Archived') : '' }}</p>
        <p class="mb-4 whitespace-pre-line">{{ $job->description }}</p>
        @if($job->submitted_at)
            <p class="text-sm">{{ __('Submitted:') }} {{ \App\Services\Localization::dateTime($job->submitted_at) }}</p>
        @endif
        @if($job->reviewed_at)
            <p class="text-sm">{{ __('Reviewed:') }} {{ \App\Services\Localization::dateTime($job->reviewed_at) }}</p>
        @endif
        @if($job->scheduled_publish_at)
            <p class="text-sm">{{ __('Scheduled:') }} {{ \App\Services\Localization::dateTime($job->scheduled_publish_at) }}</p>
        @endif
        @if($job->expires_at)
            <p class="text-sm">{{ __('Expires:') }} {{ \App\Services\Localization::dateTime($job->expires_at) }}</p>
        @endif
        @if($job->rejection_reason)
            <p class="mt-3 text-sm text-red-700">{{ __('Rejection reason:') }} {{ $job->rejection_reason }}</p>
        @endif
        @include('employer_job_post.lifecycle-controls', ['canApprove' => auth()->user()->can('publish', $job)])
        @can('update', $job)
            <a class="mt-3 inline-block text-sm text-indigo-700 underline" href="{{ route('employer-job-post.edit', $job) }}">{{ __('Edit job') }}</a>
        @endcan
    </x-job-card>
</x-layout>
