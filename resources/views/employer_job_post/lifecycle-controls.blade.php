@php
    $state = $job->effectiveStatus();
@endphp
@unless($job->trashed())
    @if(in_array($state, [\App\Enums\JobStatus::Draft, \App\Enums\JobStatus::Rejected], true))
        <form class="mt-2" method="POST" action="{{ route('employer-job-post.submit-review', $job) }}">
            @csrf
            @method('PATCH')
            <x-button>{{ __('Submit for approval') }}</x-button>
        </form>
    @endif

    @if($canApprove && in_array($state, [\App\Enums\JobStatus::Draft, \App\Enums\JobStatus::PendingApproval], true))
        <form class="mt-3 space-y-2" method="POST" action="{{ route('employer-job-post.publish', $job) }}">
            @csrf
            @method('PATCH')
            @if($state === \App\Enums\JobStatus::PendingApproval)
                <input type="hidden" name="review_version" value="{{ $job->review_version }}">
            @endif
            <label class="block text-sm">{{ __('Schedule publication (UTC, blank for immediate)') }}
                <input class="block rounded border border-slate-300 p-2" type="datetime-local" name="scheduled_publish_at">
            </label>
            <label class="block text-sm">{{ __('Optional expiry (UTC)') }}
                <input class="block rounded border border-slate-300 p-2" type="datetime-local" name="expires_at">
            </label>
            <x-button>{{ $state === \App\Enums\JobStatus::PendingApproval ? __('Approve and publish / schedule') : __('Publish / schedule') }}</x-button>
        </form>
    @endif

    @if($state === \App\Enums\JobStatus::PendingApproval && $canApprove)
        <form class="mt-3 space-y-2" method="POST" action="{{ route('employer-job-post.reject', $job) }}">
            @csrf
            @method('PATCH')
            <input type="hidden" name="review_version" value="{{ $job->review_version }}">
            <label class="block text-sm">{{ __('Rejection reason') }}
                <textarea class="block w-full rounded border border-slate-300 p-2" name="reason" maxlength="500" required></textarea>
            </label>
            <x-button>{{ __('Reject') }}</x-button>
        </form>
    @endif

    @if($state === \App\Enums\JobStatus::PendingApproval || ($state === \App\Enums\JobStatus::Scheduled && $canApprove))
        <form class="mt-3" method="POST" action="{{ route('employer-job-post.cancel-review', $job) }}">
            @csrf
            @method('PATCH')
            <input type="hidden" name="expected_status" value="{{ $job->status->value }}">
            <input type="hidden" name="review_version" value="{{ $job->review_version }}">
            <x-button>{{ $state === \App\Enums\JobStatus::Scheduled ? __('Cancel schedule') : __('Withdraw review request') }}</x-button>
        </form>
    @endif

    @if($state === \App\Enums\JobStatus::Published)
        <form class="mt-3" method="POST" action="{{ route('employer-job-post.close', $job) }}">
            @csrf
            @method('PATCH')
            <x-button>{{ __('Close job') }}</x-button>
        </form>
    @endif
@endunless
