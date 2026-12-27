<div>
    <x-label for="work_arrangement">{{ __('Work arrangement') }}</x-label>
    <select name="work_arrangement" class="block w-full rounded border-slate-300">
        <option value="">{{ __('Unspecified') }}</option>
        @foreach(\App\Enums\WorkArrangement::cases() as $option)
            <option value="{{ $option->value }}" @selected(old('work_arrangement', isset($job) ? $job->work_arrangement?->value : null) === $option->value)>{{ $option->label() }}</option>
        @endforeach
    </select>
</div>
<div>
    <x-label for="employment_type">{{ __('Employment type') }}</x-label>
    <select name="employment_type" class="block w-full rounded border-slate-300">
        <option value="">{{ __('Unspecified') }}</option>
        @foreach(\App\Enums\EmploymentType::cases() as $option)
            <option value="{{ $option->value }}" @selected(old('employment_type', isset($job) ? $job->employment_type?->value : null) === $option->value)>{{ $option->label() }}</option>
        @endforeach
    </select>
</div>
<div class="col-span-2">
    <x-label for="skills">{{ __('Required skills (up to 20)') }}</x-label>
    <input type="hidden" name="skills_present" value="1">
    <select name="skills[]" multiple size="6" class="block w-full rounded border-slate-300">
        @foreach($skills as $skill)
            <option value="{{ $skill->id }}" @selected(in_array((string) $skill->id, array_map('strval', array_filter((array) old('skills', old('skills_present') ? [] : $selectedSkills), 'is_scalar')), true))>{{ $skill->name }}</option>
        @endforeach
    </select>
    @error('skills') <p class="text-sm text-red-700">{{ $message }}</p> @enderror
    @error('skills.*') <p class="text-sm text-red-700">{{ $message }}</p> @enderror
</div>
