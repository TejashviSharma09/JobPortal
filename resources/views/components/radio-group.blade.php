<div>
    @if( $allOption )
        <label for="{{ $name }}" class="mb-1 flex items-center">
            <input type="radio" id="{{ $name }}" name="{{ $name }}" value="" 
            @checked(!request($name)) />
            <span class="ml-1">{{ __('All') }}</span>
        </label>
    @endif
    @foreach ($optionsWithLabels as $label => $option)
        <label for="{{ $option }}" class="mb-1 flex items-center">
            <input type="radio" id="{{ $option }}" name="{{ $name }}" value="{{ $option }}" 
                @checked($option === ($value ?? request($name))) 
            />
            <span class="ml-1">{{ $label }}</span>
        </label>
    @endforeach

    @error($name) 
        <div class="mt-1 text-xs text-red-500">
            {{ $message }}
        </div>
    @enderror 
    
</div>