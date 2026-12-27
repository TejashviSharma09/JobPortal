@php
    $user = auth()->user();
@endphp

<div
    x-data="{ open: false }"
    @click.outside="open = false"
    @keydown.escape.window="open = false"
    class="relative"
>
    {{-- Dropdown Trigger --}}
    <button
        type="button"
        @click="open = !open"
        :aria-expanded="open.toString()"
        aria-controls="user-dropdown-menu"
        class="flex items-center gap-2 rounded-lg
               px-3 py-2 hover:bg-slate-100
               transition-colors"
    >
        <x-avatar :user="$user" size="small" />

        <span class="hidden font-medium sm:inline">
            {{ $user->name }}
        </span>

        <svg
            class="h-4 w-4 transition-transform"
            :class="{ 'rotate-180': open }"
            fill="none"
            viewBox="0 0 24 24"
            stroke="currentColor"
        >
            <path
                stroke-linecap="round"
                stroke-linejoin="round"
                stroke-width="2"
                d="m19 9-7 7-7-7"
            />
        </svg>
    </button>

    {{-- Dropdown Content --}}
    <div
        id="user-dropdown-menu"
        x-show="open"
        x-cloak
        x-transition
        class="absolute right-0 z-50 mt-2 w-64
               overflow-hidden rounded-xl border
               border-slate-200 bg-white shadow-lg"
    >
        {{-- User Information --}}
        <div class="flex items-center gap-3 p-4">
            <x-avatar :user="$user" size="small" />

            <div class="min-w-0">
                <p class="truncate font-semibold">
                    {{ $user->name }}
                </p>

                <p class="truncate text-xs text-slate-500">
                    {{ $user->email }}
                </p>
            </div>
        </div>

        <div class="border-t border-slate-200 py-1">

            <x-dropdown-link
                :href="route('profile.edit')"
                :active="request()->routeIs('profile.*')"
            >
                {{ __('My Profile') }}
            </x-dropdown-link>

            @if($user->hasVerifiedEmail())
                <x-dropdown-link :href="route('candidate-profile.edit')" :active="request()->routeIs('candidate-profile.*')">
                    {{ __('Candidate profile & resumes') }}
                </x-dropdown-link>
                <x-dropdown-link :href="route('my-company-invitations.index')" :active="request()->routeIs('my-company-invitations.*')">
                    {{ __('Company Invitations') }}
                </x-dropdown-link>
                <x-dropdown-link :href="route('interviews.index')" :active="request()->routeIs('interviews.*')">
                    {{ __('My Interviews') }}
                </x-dropdown-link>
                <x-dropdown-link :href="route('recommendations.index')" :active="request()->routeIs('recommendations.*')">
                    {{ __('Recommended Jobs') }}
                </x-dropdown-link>
                <x-dropdown-link :href="route('saved-searches.index')" :active="request()->routeIs('saved-searches.*')">
                    {{ __('Saved Searches') }}
                </x-dropdown-link>
                <x-dropdown-link :href="route('saved-jobs.index')" :active="request()->routeIs('saved-jobs.*')">
                    {{ __('Saved Jobs') }}
                </x-dropdown-link>
            @endif

            <x-dropdown-link
                :href="route('my-job-applications.index')"
                :active="request()->routeIs('my-job-applications.*')"
            >
                {{ __('My Applications') }}
            </x-dropdown-link>

            <x-dropdown-link
                :href="route('employer-job-post.index')"
                :active="request()->routeIs('employer-job-post.*')"
            >
                {{ __('My Job Postings') }}
            </x-dropdown-link>

        </div>

        @can('access-platform-admin')
            <div class="border-t border-slate-200 py-1">
                <x-dropdown-link :href="route('platform-admin.index')" :active="request()->routeIs('platform-admin.*')">
                    {{ __('Platform administration') }}
                </x-dropdown-link>
            </div>
        @endcan

        {{-- Logout --}}
        <div class="border-t border-slate-200 py-1">
            <form
                method="POST"
                action="{{ route('auth.destroy') }}"
            >
                @csrf
                @method('DELETE')

                <button
                    type="submit"
                    class="w-full px-4 py-2.5 text-left
                           text-sm text-red-600
                           hover:bg-red-50"
                >
                    {{ __('Logout') }}
                </button>
            </form>
        </div>
    </div>
</div>