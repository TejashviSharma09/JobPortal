<x-layout>
    <x-card>

        <h1 class="text-2xl font-bold mb-6">
            {{ __('My Profile') }}
        </h1>

        <p class="mb-6 text-sm">
            <a href="{{ route('security.index') }}" class="font-medium text-indigo-600 hover:underline">
                {{ __('Account security') }}
            </a>
        </p>

        <form
            action="{{ route('profile.update') }}"
            method="POST"
            enctype="multipart/form-data"
            class="space-y-5"
        >
            @csrf
            @method('PATCH')

            <div class="flex items-center gap-5">

                <x-avatar :user="$user" size="large" />

                <div>
                    <x-label for="avatar">
                        {{ __('Profile picture') }}
                    </x-label>

                    <input
                        id="avatar"
                        type="file"
                        name="avatar"
                        accept="image/jpeg,image/png,image/webp"
                        class="text-sm w-full"
                    >

                    <p class="text-xs text-slate-500 mt-2">
                        {{ __('JPG, PNG or WebP. Maximum 5 MB.') }}
                    </p>

                    @error('avatar')
                        <p class="text-red-500 text-sm">
                            {{ $message }}
                        </p>
                    @enderror
                </div>

            </div>

            <hr>

            @foreach([
                'name' => __('Full Name'),
                'email' => __('Email Address'),
                'phone' => __('Phone Number')
            ] as $field => $label)

                <div>
                    <x-label :for="$field">
                        {{ $label }}
                    </x-label>

                    <x-text-input
                        :name="$field"
                        :value="$user->$field"
                        :placeholder="$label"
                        :form-ref="null"
                        :type="match($field) {
                            'email' => 'email',
                            'phone' => 'tel',
                            default => 'text'
                        }"
                    />
                </div>

            @endforeach

            <div>
                <x-label for="bio">{{ __('Bio') }}</x-label>

                <x-text-input
                    name="bio"
                    :value="$user->bio"
                    :placeholder="__('Tell us about yourself')"
                    :form-ref="null"
                    type="textarea"
                    rows="4"
                    maxlength="1000"
                />
            </div>

            <div>
                <input type="hidden" name="recruitment_digest_enabled" value="0">
                <label class="flex items-center gap-2 text-sm">
                    <input type="checkbox" name="recruitment_digest_enabled" value="1"
                        @checked(old('recruitment_digest_enabled', $user->recruitment_digest_enabled))>
                    {{ __('Daily recruitment digest in my company dashboard') }}
                </label>
                @error('recruitment_digest_enabled') <p class="text-red-600 text-sm">{{ $message }}</p> @enderror
            </div>

            <x-label for="current_password">
                {{ __('Current password') }}
            </x-label>

            <x-text-input
                name="current_password"
                type="password"
                :form-ref="null"
            />

            <p class="text-xs text-slate-500">
                {{ __('Required when changing your email address.') }}
            </p>

            <x-button>
                {{ __('Save Changes') }}
            </x-button>

        </form>

        @if($user->avatar_path)

            <form
                action="{{ route('profile.avatar.destroy') }}"
                method="POST"
                class="mt-4"
            >
                @csrf
                @method('DELETE')

                <button type="submit" class="text-red-600 text-sm">
                    {{ __('Remove profile picture') }}
                </button>
            </form>

        @endif

    </x-card>
</x-layout>