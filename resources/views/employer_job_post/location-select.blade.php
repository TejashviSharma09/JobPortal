<label class="mt-2 block text-xs" for="location_id">{{ __('Structured location (optional; overrides text)') }}</label>
<select class="w-full rounded-md border p-2 text-sm" name="location_id" id="location_id">
    <option value="">{{ __('Use legacy location text') }}</option>
    @foreach($locations as $location)
        <option value="{{ $location->id }}" @selected((string) old('location_id', $selectedLocation) === (string) $location->id)>{{ $location->display_name }}</option>
    @endforeach
</select>
@error('location_id') <p class="text-xs text-red-600">{{ $message }}</p> @enderror