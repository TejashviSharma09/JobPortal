<x-layout>
    <x-breadcrumbs :links="[__('My Job Postings') => route('employer-job-post.index', ['company_id' => $company->id]), __('Create') => '#']" class="mb-4" />
    <x-card class="mb-8">
        <form action="{{ route('employer-job-post.store') }}" method="POST">
            @csrf 
            <input type="hidden" name="company_id" value="{{ $company->id }}">
           <p class="mb-4 font-medium">{{ __('Posting for') }} {{ $company->name }}</p>

            <div class="mb-4 grid grid-cols-2 gap-4">
                <div>
                    <x-label for="title" :required="true">{{ __('Job Title') }}</x-label>
                    <x-text-input name="title" />
                </div>
                <div>
                    <x-label for="location" :required="true">{{ __('Location') }}</x-label>
                    <x-text-input name="location" />
                    @include('employer_job_post.location-select', ['selectedLocation' => null])
                </div>
                <div class="col-span-2">
                    <x-label for="salary" :required="true">{{ __('Salary (minimum or legacy amount)') }}</x-label>
                    <x-text-input name="salary" type="number" />
                    @include('employer_job_post.compensation-fields')
                </div>
                <div class="col-span-2">
                    <x-label for="description" :required="true">{{ __('Description') }}</x-label>
                    <x-text-input name="description" type="textarea" />
                </div>
                <div>
                    <x-label for="experience" :required="true">{{ __('Experience') }}</x-label>
                    <x-radio-group name="experience" :value="old('experience')" :allOption="false"
                        :options="\App\Enums\ExperienceLevel::options()"
                    />
                </div>
                <div>
                    <x-label for="category" :required="true">{{ __('Category') }}</x-label>
                    <x-radio-group name="category" :value="old('category')" :allOption="false" 
                        :options="\App\Models\Job::$categories" 
                    />
                </div>
                
                @include('employer_job_post.discovery-fields')
                <div class="col-span-2">
                    <x-button class="w-full">{{ __('Save draft') }}</x-button>
                </div>

            </div>

        </form> 
    </x-card>
</x-layout>