<nav class="mb-4 flex flex-wrap gap-4 text-sm">
    <a class="underline" href="{{ route('platform-admin.index') }}">{{ __('Overview') }}</a>
    <a class="underline" href="{{ route('platform-admin.companies') }}">{{ __('Companies') }}</a>
    <a class="underline" href="{{ route('platform-admin.jobs') }}">{{ __('Jobs') }}</a>
    <a class="underline" href="{{ route('platform-admin.reports') }}">{{ __('Reports') }}</a>
    <a class="underline" href="{{ route('platform-admin.audit') }}">{{ __('Audit history') }}</a>
    <a class="underline" href="{{ route('platform-admin.payments') }}">{{ __('Payments') }}</a>
</nav>
@include('discovery.errors')
