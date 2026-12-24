<x-layout>
    <a class="text-sm text-indigo-700 underline" href="{{ route('employer-job-post.index', ['company_id' => $company->id]) }}">Back to company jobs</a>
    <h1 class="my-4 text-xl font-semibold">Edit company profile</h1>
    <x-card>
        <form method="POST" action="{{ route('company-profile.update', $company) }}" class="space-y-4">
            @csrf
            @method('PATCH')
            <div>
                <x-label for="name" :required="true">Company name</x-label>
                <x-text-input name="name" :value="$company->name" />
            </div>
            <div>
                <x-label for="website">Website</x-label>
                <x-text-input name="website" type="url" :value="$company->website" />
            </div>
            <div>
                <x-label for="description">Description</x-label>
                <x-text-input name="description" type="textarea" :value="$company->description" />
            </div>
            <x-button>Save company</x-button>
        </form>
    </x-card>
</x-layout>