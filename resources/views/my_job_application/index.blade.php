<x-layout>
    <div data-realtime="applications" data-recipient="{{ auth()->id() }}" data-auto-refresh="true" hidden role="status"></div>
    <x-breadcrumbs class="mb-4" :links="[__('My Job Applications') => '#']" />

    @error('status') <p class="mb-4 text-sm text-red-600">{{ $message }}</p> @enderror

    @forelse($applications as $application) 
        @if(!$application->job)
            <x-card class="mb-4">
                <p>{{ __('Job details are currently unavailable. Your application is preserved.') }}</p>
                @include('my_job_application.status', ['application' => $application])
            </x-card>
        @else
            <x-job-card :job="$application->job">
                <p class="mb-2 text-sm">{{ __('Job:') }} {{ $application->job->effectiveStatus()->label() }}{{ $application->job->trashed() ? ' · '.__('Archived') : '' }}</p>
                @include('my_job_application.status', ['application' => $application])
            </x-job-card>
        @endif
    @empty 
        <div class="rounded-md border border-dashed border-slate-300 p-8 bg-white">
            <div class="text-center font-medium">{{ __('No job applications yet') }}</div>
            <div class="text-center">{{ __('Find jobs') }} <a class="underline" href="{{ route('jobs.index') }}">{{ __('here') }}</a>.</div>
        </div>
    @endforelse 

    {{ $applications->links() }}

</x-layout>