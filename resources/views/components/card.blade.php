<!-- <article class="p-4 rounded-md border border-slate-300 bg-white shadow-sm"> -->
<!-- <article {{ $attributes->merge(["class" => "p-4 rounded-md border border-slate-300 bg-white shadow-sm"]) }}> -->
<article {{ $attributes->class("p-4 rounded-md border border-slate-300 bg-white shadow-sm") }}>
    {{ $slot }}
</article>