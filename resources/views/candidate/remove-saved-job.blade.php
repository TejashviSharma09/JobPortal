<form method="POST" action="{{ route('saved-jobs.destroy', $jobId) }}" class="mt-2">
    @csrf
    @method('DELETE')
    <x-button>{{ __('Remove') }}</x-button>
</form>
