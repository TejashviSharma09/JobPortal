<x-layout>

    <x-card>

        <h1 class="text-2xl font-bold mb-6">
            My Profile
        </h1>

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
                    <label for="avatar"
                           class="block font-medium mb-2">
                        Profile picture
                    </label>

                    <input
                        id="avatar"
                        type="file"
                        name="avatar"
                        accept="image/jpeg,image/png,image/webp"
                        class="text-sm w-full"
                    >

                    <p class="text-xs text-slate-500 mt-2">
                        JPG, PNG or WebP. Maximum 5 MB.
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
                'name' => 'Full Name',
                'email' => 'Email Address',
                'phone' => 'Phone Number'
            ] as $field => $label)

                <div>
                    <label for="{{ $field }}"
                           class="block font-medium mb-1">
                        {{ $label }}
                    </label>

                    <input
                        id="{{ $field }}"
                        name="{{ $field }}"
                        type="{{ match($field) {
                            'email' => 'email',
                            'phone' => 'tel',
                            default => 'text'
                        } }}"
                        value="{{ old($field, $user->$field) }}"
                        class="w-full rounded-md border
                               border-slate-300 p-2"
                    >

                    @error($field)
                        <p class="text-red-500 text-sm">
                            {{ $message }}
                        </p>
                    @enderror
                </div>

            @endforeach

            <div>
                <label for="bio"
                       class="block font-medium mb-1">
                    Bio
                </label>

                <textarea
                    id="bio"
                    name="bio"
                    rows="4"
                    maxlength="1000"
                    class="w-full rounded-md border
                           border-slate-300 p-2"
                >{{ old('bio', $user->bio) }}</textarea>

                @error('bio')
                    <p class="text-red-500 text-sm">
                        {{ $message }}
                    </p>
                @enderror
            </div>

            <x-button>
                Save Changes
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

                <button class="text-red-600 text-sm">
                    Remove profile picture
                </button>

            </form>

        @endif

    </x-card>

</x-layout>