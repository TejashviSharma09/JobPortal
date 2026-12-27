<x-layout>
    <h1 class="mb-4 text-xl font-semibold">{{ __('Candidate profile') }}</h1>
    <x-card class="mb-4">
        <form action="{{ route('candidate-profile.update') }}" method="POST" class="space-y-4">
            @csrf
            @method('PATCH')
            <div>
                <x-label for="headline">{{ __('Professional headline') }}</x-label>
                <x-text-input name="headline" :value="$profile?->headline" />
            </div>
            <div>
                <x-label for="experience_months">{{ __('Experience (months)') }}</x-label>
                <x-text-input name="experience_months" type="number" :value="$profile?->experience_months" />
            </div>
            <div>
                <label for="location_id" class="block text-sm font-medium">{{ __('Location') }}</label>
                <select name="location_id" id="location_id" class="w-full rounded border border-slate-300 bg-white p-2">
                    <option value="">{{ __('Not specified') }}</option>
                    @foreach($locations as $location)
                        <option value="{{ $location->id }}" @selected(old('location_id', $profile?->location_id) == $location->id)>{{ $location->display_name }}</option>
                    @endforeach
                </select>
                @error('location_id') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="visibility" class="block text-sm font-medium">{{ __('Profile visibility') }}</label>
                <select name="visibility" id="visibility" class="w-full rounded border border-slate-300 bg-white p-2">
                    <option value="private" @selected(old('visibility', $profile?->visibility?->value ?? 'private') === 'private')>{{ __('Private (only you)') }}</option>
                    <option value="recruiters" @selected(old('visibility', $profile?->visibility?->value) === 'recruiters')>{{ __('Recruiters (opt in)') }}</option>
                </select>
                <p class="mt-1 text-sm text-slate-600">{{ __('Opting in shares your name, headline, location, skills, education and work history with active recruiters. Your contact details and saved resumes stay private. Submitted CVs and application records remain available under existing application permissions regardless of this setting.') }}</p>
                @error('visibility') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
            </div>
            <fieldset>
                <legend class="mb-2 text-sm font-medium">{{ __('Skills (up to 50)') }}</legend>
                <input type="hidden" name="skills_present" value="1">
                @php
                    $chosen = old('skills', old('skills_present') ? [] : $selectedSkills);
                    $chosen = is_array($chosen) ? $chosen : [];
                @endphp
                <div class="grid grid-cols-2 gap-2 max-h-56 overflow-y-auto">
                    @forelse($skills as $skill)
                        <label class="flex items-center gap-2 text-sm">
                            <input type="checkbox" name="skills[]" value="{{ $skill->id }}" @checked(in_array($skill->id, $chosen))>
                            {{ $skill->name }}
                        </label>
                    @empty
                        <p>{{ __('No skills have been added to the catalogue yet.') }}</p>
                    @endforelse
                </div>
                @error('skills') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                @error('skills.*') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
            </fieldset>
            <x-button>{{ __('Save profile') }}</x-button>
        </form>
    </x-card>

    @include('candidate.history-section', ['kind' => 'education', 'heading' => __('Education'), 'entries' => $profile?->educations ?? collect(), 'fields' => ['institution' => __('Institution'), 'qualification' => __('Qualification')]])
    @include('candidate.history-section', ['kind' => 'work', 'heading' => __('Work experience'), 'entries' => $profile?->workExperiences ?? collect(), 'fields' => ['employer' => __('Employer'), 'title' => __('Job title')]])

    <x-card>
        <h2 class="mb-2 text-lg font-medium">{{ __('Saved resumes') }}</h2>
        <p class="mb-4 text-sm">{{ __('Private PDF files, up to 2 MB each. Save up to 20 resumes and choose one when applying for a job.') }}</p>
        <form action="{{ route('resumes.store') }}" method="POST" enctype="multipart/form-data" class="mb-4 space-y-2">
            @csrf
            <label for="resume" class="block text-sm font-medium">{{ __('Upload resume') }}</label>
            <input type="file" name="resume" id="resume" accept="application/pdf,.pdf" required>
            @error('resume') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
            <x-button>{{ __('Upload PDF') }}</x-button>
        </form>
        <ul class="divide-y divide-slate-200">
            @forelse($resumes as $resume)
                <li class="flex justify-between gap-4 py-3 text-sm">
                    <span class="break-all">{{ $resume->original_name }} ({{ \App\Services\Localization::number($resume->size_bytes / 1024, 1) }} KB)</span>
                    <a class="text-indigo-700 underline" href="{{ route('resumes.show', $resume) }}">{{ __('Download') }}</a>
                </li>
            @empty
                <li>{{ __('No saved resumes.') }}</li>
            @endforelse
        </ul>
        {{ $resumes->links() }}
    </x-card>
</x-layout>