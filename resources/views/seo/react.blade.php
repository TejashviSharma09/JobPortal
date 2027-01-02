<!doctype html>
<html lang="{{ $page->locale }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $page->title }}</title>
    <meta data-seo name="description" content="{{ $page->description }}">
    <meta data-seo name="robots" content="{{ $page->robots }}">
    @if ($page->canonical)
        <link data-seo rel="canonical" href="{{ $page->canonical }}">
        <meta data-seo property="og:url" content="{{ $page->canonical }}">
    @endif
    <meta data-seo property="og:title" content="{{ $page->title }}">
    <meta data-seo property="og:description" content="{{ $page->description }}">
    <meta data-seo property="og:type" content="website">
    <meta data-seo name="twitter:card" content="summary">
    <meta data-seo name="twitter:title" content="{{ $page->title }}">
    <meta data-seo name="twitter:description" content="{{ $page->description }}">
    @foreach ($page->alternates as $language => $url)
        <link data-seo rel="alternate" hreflang="{{ $language }}" href="{{ $url }}">
    @endforeach
    @if (config('seo.verification') && app(\App\Services\Seo\PublicSeo::class)->active())
        <meta name="google-site-verification" content="{{ config('seo.verification') }}">
    @endif
    @foreach ($page->structuredData as $schema)
        <script data-seo type="application/ld+json">{!! json_encode($schema, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) !!}</script>
    @endforeach
    <link rel="stylesheet" href="/assets/app.css">
    <script type="module" src="/assets/app.js"></script>
</head>
<body>
<div id="root">
    <nav aria-label="JobPortal"><a href="/jobs">JobPortal</a> · <a href="/hi/jobs" lang="hi">हिन्दी</a></nav>
    <main>
        @if ($page->status === 404)
            <h1>Page not found</h1><a href="/jobs">Browse jobs</a>
        @elseif ($job)
            <h1>{{ $job->title }}</h1>
            <p><a href="/companies/{{ $job->company_id }}">{{ $job->company->name }}</a> · {{ $job->locationRecord?->display_name ?? $job->location }}</p>
            <p class="whitespace-pre-wrap">{{ $job->description }}</p>
            <a href="/login">Sign in to apply</a>
        @elseif ($company)
            <h1>{{ $company->name }}</h1>
            <p class="whitespace-pre-wrap">{{ $company->description }}</p>
        @else
            <h1>{{ $page->locale === 'hi' ? 'नौकरियाँ खोजें' : 'Explore jobs' }}</h1>
            <ul>
                @foreach ($jobs as $listing)
                    <li><a href="/jobs/{{ $listing->id }}">{{ $listing->title }}</a></li>
                @endforeach
            </ul>
        @endif
    </main>
</div>
</body>
</html>
