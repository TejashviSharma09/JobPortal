{{-- dd($url) --}}
@if($url)
    <img
        src="{{ $url }}"
        alt="{{ __('Profile picture of :name', ['name' => $user->name]) }}"
        {{ $attributes->class([
            $classes,
            'rounded-full object-cover'
        ]) }}
    >
@else
    <div {{ $attributes->class([
        $classes,
        'rounded-full bg-slate-600 text-white',
        'flex items-center justify-center'
    ]) }}>
        {{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}
    </div>
@endif