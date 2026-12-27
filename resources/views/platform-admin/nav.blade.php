<nav class="mb-4 flex flex-wrap gap-4 text-sm">
    <a class="underline" href="{{ route('platform-admin.index') }}">Overview</a>
    <a class="underline" href="{{ route('platform-admin.companies') }}">Companies</a>
    <a class="underline" href="{{ route('platform-admin.jobs') }}">Jobs</a>
    <a class="underline" href="{{ route('platform-admin.reports') }}">Reports</a>
    <a class="underline" href="{{ route('platform-admin.audit') }}">Audit history</a>
</nav>
@include('discovery.errors')
