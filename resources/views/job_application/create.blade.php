<x-layout>
    <x-breadcrumbs class="mb-4" 
        :links="[__('Jobs') => route('jobs.index'), $job->title => route('jobs.show', $job), __('Apply') => '#']" />
    
    <x-job-card :$job />
    
    <x-card>
        <h2 class="mb-4 text-lg font-medium">
            {{ __('Your Job Application') }}
        </h2>
        <form action="{{ route("job.application.store", $job) }}" method="POST" enctype="multipart/form-data">
            @csrf 
            
            <div class="mb-4">
                <x-label for="expected_salary" :required="true" class="mb-2 block text-sm font-medium text-slate-900">
                    {{ __('Expected Salary (whole amount)') }}
                </x-label>
                <x-text-input type="number" name="expected_salary" />
                <p class="text-xs text-slate-500">{{ __('Optionally specify both currency and period; otherwise the amount remains legacy/units unspecified.') }}</p>
                <x-label for="expected_salary_currency">{{ __('Currency (three-letter code)') }}</x-label>
                <x-text-input name="expected_salary_currency" placeholder="INR" />
                <label for="expected_salary_period" class="block text-sm font-medium">{{ __('Salary period') }}</label>
                <select id="expected_salary_period" name="expected_salary_period" class="w-full rounded border border-slate-300 bg-white p-2">
                    <option value="">{{ __('Not specified') }}</option>
                    @foreach(\App\Enums\SalaryPeriod::cases() as $period)
                        <option value="{{ $period->value }}" @selected(old('expected_salary_period') === $period->value)>{{ $period->label() }}</option>
                    @endforeach
                </select>
                @error('expected_salary_period') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
            </div>
            <div class="mb-4">
                <label for="resume_id" class="mb-2 block text-sm font-medium">{{ __('Saved resume (optional)') }}</label>
                <select name="resume_id" id="resume_id" class="w-full rounded border border-slate-300 bg-white p-2">
                    <option value="">{{ __('Upload a new CV instead') }}</option>
                    @foreach($resumes as $resume)
                        <option value="{{ $resume->id }}" @selected(old('resume_id') == $resume->id)>{{ $resume->original_name }}</option>
                    @endforeach
                </select>
                @error('resume_id') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                <p class="mt-2 text-sm">{{ __('Choose one saved resume or upload one new PDF (not both).') }}</p>
                <a class="text-sm text-indigo-700 underline" href="{{ route('candidate-profile.edit') }}">{{ __('Manage saved resumes') }}</a>
            </div>
            <div class="mb-4">
                <x-label for="cv" class="mb-2 block text-sm font-medium text-slate-900">{{ __('Upload CV') }}</x-label>
                <x-text-input type="file" name="cv" />
            </div>
            
            <x-button class="w-full">
                {{ __('Apply') }}
            </x-button>
        </form>
    </x-card>
</x-layout>
