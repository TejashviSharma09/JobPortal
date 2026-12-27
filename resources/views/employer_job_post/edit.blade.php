<x-layout>
    <x-breadcrumbs :links="[__('My Job Postings') => route('employer-job-post.index', ['company_id' => $job->company_id]), __('Edit Job') => '#']" class="mb-4" />
    <x-card class="mb-8">
        <form action="{{ route('employer-job-post.update', $job) }}" method="POST">
            @csrf 
            @method("PUT") 

            <div class="mb-4 grid grid-cols-2 gap-4">
                <div>
                    <x-label for="title" :required="true">{{ __('Job Title') }}</x-label>
                    <x-text-input name="title" :value="$job->title" />
                </div>
                <div>
                    <x-label for="location" :required="true">{{ __('Location') }}</x-label>
                    <x-text-input name="location" :value="$job->location" />
                    @include('employer_job_post.location-select', ['selectedLocation' => $job->location_id])
                </div>
                <div class="col-span-2">
                    <x-label for="salary" :required="true">{{ __('Salary') }}</x-label>
                    @if($job->hasStructuredSalaryData())
                        <input type="hidden" name="salary" value="{{ $job->salary }}">
                        <p>{{ $job->compensationLabel() }}</p>
                        <p class="text-xs text-slate-500">{{ __('Existing structured compensation is preserved in this phase.') }}</p>
                    @else
                        <x-text-input name="salary" type="number" :value="$job->salary" />
                        @include('employer_job_post.compensation-fields')
                    @endif
                </div>
                <div class="col-span-2">
                    <x-label for="description" :required="true">{{ __('Description') }}</x-label>
                    <x-text-input name="description" type="textarea" :value="$job->description" />
                </div>
                <div>
                    <x-label for="experience" :required="true">{{ __('Experience') }}</x-label>
                    <x-radio-group name="experience" :value="$job->experience->value" :allOption="false"
                        :options="\App\Enums\ExperienceLevel::options()" />
                </div>
                <div>
                    <x-label for="category" :required="true">{{ __('Category') }}</x-label>
                    <x-radio-group name="category" :value="$job->category" :allOption="false" 
                        :options="\App\Models\Job::$categories" 
                    />
                </div>
                
                @include('employer_job_post.discovery-fields')
                <div class="col-span-2">
                    <x-button class="w-full">{{ __('Update') }}</x-button>
                </div>

            </div>

        </form> 
    </x-card>
</x-layout>