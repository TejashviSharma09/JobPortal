@php 
    $displayValue = old($name, $value); 

    if (!is_scalar($displayValue) ||
        in_array($type, ['password', 'file'], true)) {
        $displayValue = '';
    }
@endphp 
<div class="relative">
    @if("textarea" !== $type) 
        @if( $formRef )
        {{--  
        <button type="button" class="absolute top-0 right-0 h-full flex items-center pr-2" 
            onclick="document.getElementById('{{ $name }}').value = ''; document.getElementById('{{ $formId }}').submit(); "> 
        --}}
        <button type="button" class="absolute top-0 right-0 h-full flex items-center pr-2" 
            @click="$refs['input-{{ $name }}'].value=''; $refs['{{ $formRef }}'].submit(); ">

            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" 
                class="size-4 text-slate-500">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
            </svg>

            </button>
        @endif 
        {{-- 
        <input x-ref="input-{{ $name }}" type="{{ $type }}" placeholder="{{ $placeholder }}" 
            value="{{ $value }}" name="{{ $name }}" id="{{ $name }}" 
            class="w-full rounded-md border-0 py-1.5 px-2.5 pr-8 text-sm ring-1 ring-slate-300 placeholder:text-slate-400 focus:ring-2"
        />
        --}}

        <input x-ref="input-{{ $name }}" type="{{ $type }}" placeholder="{{ $placeholder }}" 
            value="{{ $displayValue }}" name="{{ $name }}" id="{{ $name }}" 
            @class([
                "w-full rounded-md border-0 py-1.5 px-2.5 text-sm ring-1 placeholder:text-slate-400 focus:ring-2", 
                "pr-8" => $formRef, 
                "ring-slate-300" => !$errors->has($name), 
                "ring-red-300" => $errors->has($name)
            ])
        />
    @else
        <textarea name="{{ $name }}" id="{{ $name }}" 
            @class([
                    "w-full rounded-md border-0 py-1.5 px-2.5 text-sm ring-1 placeholder:text-slate-400 focus:ring-2", 
                    "pr-8" => $formRef, 
                    "ring-slate-300" => !$errors->has($name), 
                    "ring-red-300" => $errors->has($name)
                ])
        >
            {{ $displayValue }}
        </textarea>
    
    @endif

    @error($name) 
        <div class="mt-1 text-xs text-red-500">
            {{ $message }}
        </div>
    @enderror 

</div>