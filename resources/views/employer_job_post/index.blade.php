<x-layout>
    <x-breadcrumbs class="mb-4" :links="['My Jobs' => '#']" />

    <div class="mb-8 flex items-center justify-between">
        <div>
            <h1 class="text-xl font-semibold">{{ $company->name }}</h1>
            <a class="text-sm text-indigo-600 underline" href="{{ route('recruiting-companies.index') }}">Switch company</a>
            @can('update', $company)
                <a class="ml-2 text-sm text-indigo-600 underline" href="{{ route('company-profile.edit', $company) }}">Company profile</a>
            @endcan
            @can('manageRecruiters', $company)
                <a class="ml-2 text-sm text-indigo-600 underline" href="{{ route('company-members.index', $company) }}">Members</a>
            @endcan
        </div>
        <x-link-button :href="route('employer-job-post.create', ['company_id' => $company->id])">Add new</x-link-button>
    </div>

    @forelse ( $jobs as $job ) 
        <x-job-card :$job>
            <div class="mb-4 text-sm text-slate-500">
                
                {{ $job->job_applications_count }} Applications
                <x-link-button :href="route('employer-job-post.applications', $job)">View Applications</x-link-button>
            </div>

            {{-- All rows are already authorized by the company query. Object policies
                 re-check membership independently on every direct request. --}}
            <div class="flex space-x-2 items-center">
                
                @if(!$job->trashed() && !$job->job_applications_count)
                    <x-link-button :href="route('employer-job-post.edit', $job)">Edit</x-link-button>
                @endif

                @if($job->trashed())
                    <form action="{{ route('employer-job-post.restore', $job) }}" method="POST">
                        @csrf
                        @method('PATCH')
                        <x-button>Restore</x-button>
                    </form>
                @else
                    <form action="{{ route('employer-job-post.destroy', $job) }}" method="POST">
                        @csrf
                        @method('DELETE')

                        <x-button>Delete</x-button>
                    </form>
                @endif 

            </div>
        </x-job-card>
    @empty 
        <p>No jobs yet.</p>
    @endforelse 

    {{ $jobs->links() }}
    
    
</x-layout>