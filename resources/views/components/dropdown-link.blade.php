@props(['active' => false])

<a
    {{ $attributes->class([
        'block px-4 py-2.5 text-sm transition-colors',
        'bg-slate-100 font-semibold text-slate-900' => $active,
        'text-slate-700 hover:bg-slate-50' => !$active,
    ]) }}
>
    {{ $slot }}
</a>