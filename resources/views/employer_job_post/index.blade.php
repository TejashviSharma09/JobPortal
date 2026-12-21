<x-layout>
    {{-- dd(auth()->user()->employer->jobs()->get()) --}}
    {{-- diff btw user()->employer->jobs() vs user()->employer()->jobs() --}}

    <x-breadcrumbs class="mb-4" :links="['My Jobs' => '#']" />

    <div class="mb-8 text-right">
        <x-link-button href="{{ route('employer-job-post.create') }}">Add new</x-link-button>
    </div>

    {{-- dd($jobs) --}}

    @forelse ( $jobs as $job ) 
        <x-job-card :$job>
            <div class="mb-4 text-sm text-slate-500">
                {{-- 
                @forelse ( $job->jobApplications as $application ) 
                    <div class="mb-4 flex items-center justify-between">
                        <div>
                            <div>{{ $application->user->name }}</div>
                            <div>{{ $application->created_at->diffForHumans() }}</div>
                            <!-- @if($application->cv_path) -->
                                <!-- @can('downloadCV', $application) -->
                                    <x-link-button href="{{ route('job-applications.cv.download', $application) }}" class="underline !border-none !shadow-none !p-0 hover:!bg-transparent">
                                        Download CV
                                    </x-link-button>
                                <!-- @endcan  -->
                            <!-- @endif -->
                        </div>
                        <div>
                            ${{ number_format($application->expected_salary) }} 
                        </div>
                    </div>
                @empty 
                    No applications yet
                @endforelse 
                --}}
                {{ $job->job_applications_count }} Applications
                <x-link-button class="inline-block mt-1"
                    :href="route('employer-job-post.applications', $job)">
                    View Applications
                </x-link-button>
            </div>

            <div class="flex space-x-2 items-center">
                @can('update', $job)
                    <x-link-button :href="route('employer-job-post.edit', $job)">
                        Edit
                    </x-link-button>
                @endcan

                @can('restore', $job)
                    <form action="{{ route('employer-job-post.restore', $job) }}" method="POST">
                        @csrf
                        @method('PATCH')
                        <x-button>Restore</x-button>
                    </form>
                @endcan

                @can('delete', $job)
                    <form action="{{ route('employer-job-post.destroy', $job) }}" method="POST" >
                        @csrf 
                        @method("DELETE") 

                        <x-button>Delete</x-button>
                    </form>
                @endcan 
            </div>
        </x-job-card>
    @empty 
        <div class="rounded-md border border-dashed border-slate-300 p-8 bg-slate-300">
            <div class="text-center font-medium">
                No jobs yet 
            </div>
            <div class="text-center">
                Post your first job <a class="text-indigo-500 hover:underline" 
                    href="{{ route('employer-job-post.create') }}">here!</a>
            </div>

        </div>
    @endforelse 

    {{ $jobs->links() }}
    
    
</x-layout>