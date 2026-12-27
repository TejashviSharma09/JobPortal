<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <meta name="csrf-token" content="{{ csrf_token() }}">
        <title>{{ config('app.name', 'Job Portal') }}</title>

        <!-- @vite('resources/css/app.css') -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])

    </head>
    <!-- <body class="bg-[#FDFDFC] dark:bg-[#0a0a0a] text-[#1b1b18] flex p-6 lg:p-8 items-center lg:justify-center min-h-screen flex-col"> -->
    <body class="mx-auto mt-10 max-w-2xl text-slate-700 bg-gradient-to-r from-green-100 to-blue-200">
        <nav class="mb-8 flex justify-between text-lg font-medium">
            <ul class="flex space-x-2">
                <li class="border border-slate-400 text-sm p-1"><a href="{{ route("jobs.index") }}">{{ __('Home') }}</a></li>
            </ul>
            <ul class="flex space-x-2">
                {{-- 
                @auth
                    <li class="flex items-center">
                        <a href="{{ route('profile.edit') }}"
                        class="flex items-center gap-2">

                            <x-avatar
                                :user="auth()->user()"
                                size="small"
                            />

                            <span class="text-sm font-medium">
                                {{ auth()->user()->name }}
                            </span>
                        </a>
                    </li>
                    <li class="flex items-center text-sm">
                        <a href="{{ route('my-job-applications.index') }}">
                            My Applications
                        </a>
                    </li>
                    <!-- <li class="border border-slate-400 text-sm p-1">
                        <a href="{{ route("my-job-applications.index") }}">
                            {{ auth()->user()->name ?? "Anonymous" }}
                        </a>
                    </li> -->
                    <li class="border border-slate-400 text-sm p-1">
                        <a href="{{ route('employer-job-post.index') }}">My Job Postings</a>
                    </li>
                    <li class="border border-slate-400 text-sm p-1">
                        <form action="{{ route("auth.destroy") }}" method="POST">
                            @csrf 
                            @method("DELETE")
                            <button class="cursor-pointer">Logout</button>
                        </form>
                    </li>
                @else 
                    <li><a href="{{ route("auth.create") }}">Sign in</a></li>
                @endauth
                --}}

                @auth
                    <li>
                        <x-user-dropdown />
                    </li>
                @else
                    <li>
                        <a href="{{ route('auth.create') }}">
                            {{ __('Sign In') }}
                        </a>
                    </li>
                    <li><a href="{{ route('register') }}">{{ __('Register') }}</a></li>
                @endauth

            </ul>
        </nav>

        <form method="POST" action="{{ route('locale.update') }}" class="mb-4 flex flex-wrap items-end gap-2 text-sm">
            @csrf
            <label for="interface-locale" class="flex flex-col">{{ __('Language') }}
                <select name="locale" id="interface-locale" class="rounded border border-slate-400 bg-white p-1">
                    @foreach(\App\Services\Localization::locales() as $code => $label)
                        <option value="{{ $code }}" @selected(app()->getLocale() === $code)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label for="display-timezone" class="flex flex-col min-w-0">{{ __('Display timezone') }}
                <select name="timezone" id="display-timezone" class="max-w-full rounded border border-slate-400 bg-white p-1">
                    @foreach(\DateTimeZone::listIdentifiers() as $zone)
                        <option value="{{ $zone }}" @selected(\App\Services\Localization::timezone() === $zone)>{{ $zone }}</option>
                    @endforeach
                </select>
            </label>
            <x-button>{{ __('Save preferences') }}</x-button>
        </form>

        @foreach($errors->getBag('preferences')->all() as $message)
            <p class="mb-2 text-sm text-red-700">{{ $message }}</p>
        @endforeach
        @if(session('success')) 
            <div role="alert"
                class="my-8 p-4 rounded-md border-l-4 border-green-300 bg-green-100 text-green-700 opacity-75"
            >
                <p class="font-bold">{{ __('Success!') }}</p>
                <p>{{ session("success") }}</p>
            </div>
        @endif 

        @if(session('error')) 
            <div role="alert"
                class="my-8 p-4 rounded-md border-l-4 border-red-300 bg-red-100 text-red-700 opacity-75"
            >
                <p class="font-bold">{{ __('Error!') }}</p>
                <p>{{ session("error") }}</p>
            </div>
        @endif 

        @auth
            @unless(auth()->user()->hasVerifiedEmail() || request()->routeIs('verification.*'))
                <div class="my-4 rounded-md bg-amber-100 p-4 text-sm text-amber-900">
                    <a class="underline" href="{{ route('verification.notice') }}">{{ __('Verify your email') }}</a>
                    {{ __('to access recruitment features.') }}
                </div>
            @endunless
        @endauth
        

        {{ $slot }}
    </body>
</html>
