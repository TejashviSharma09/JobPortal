<label class="block">{{ __('Location') }}
    <select name="location_id" class="block w-full rounded border-slate-300">
        <option value="">{{ __('Any') }}</option>
        @foreach($locations as $location)
            <option value="{{ $location->id }}" @selected((string) ($filters['location_id'] ?? '') === (string) $location->id)>{{ $location->display_name }}</option>
        @endforeach
    </select>
</label>
<label class="block">{{ __('Skill name') }}
    <input name="skill_name" maxlength="100" value="{{ $filters['skill_name'] ?? '' }}" class="block w-full rounded border-slate-300" placeholder="{{ __('Search any catalogue skill') }}">
</label>
<label class="block">{{ __('Skills (all selected, up to 10)') }}
    <select name="skills[]" multiple size="5" class="block w-full rounded border-slate-300">
        @foreach($skills as $skill)
            <option value="{{ $skill->id }}" @selected(in_array($skill->id, $filters['skills'] ?? [], false))>{{ $skill->name }}</option>
        @endforeach
    </select>
</label>
