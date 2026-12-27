<?php

namespace App\Jobs;

use App\Models\Job;
use App\Models\SavedSearch;
use App\Models\User;
use App\Notifications\SavedSearchAlert;
use App\Services\JobSearchFilters;
use App\Services\RecruitmentNotificationDelivery;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;
use RuntimeException;
use Throwable;

class SendSavedSearchAlert implements ShouldQueue, ShouldBeUnique
{
    use Queueable;

    public int $tries = 5;
    public int $timeout = 60;
    public int $uniqueFor = 3600;

    public function __construct(public readonly int $searchId, public readonly int $revision, public readonly string $dueAt) {}

    public function uniqueId(): string
    {
        return "{$this->searchId}:{$this->revision}:{$this->dueAt}";
    }

    public function uniqueVia(): Repository
    {
        return Cache::store(config('recruitment.coordination_store'));
    }

    public function tags(): array
    {
        return ['recruitment', 'notifications', 'saved-search-alert'];
    }

    public function backoff(): array
    {
        return [15, 60, 120, 180];
    }

    public function handle(RecruitmentNotificationDelivery $delivery): void
    {
        try {
            $source = SavedSearch::find($this->searchId);
            if (!$source) {
                return;
            }
            DB::transaction(function () use ($source, $delivery) {
                $recipient = User::query()->lockForUpdate()->find($source->user_id);
                $search = SavedSearch::where('user_id', $source->user_id)->whereKey($source->id)->lockForUpdate()->first();
                $now = now()->startOfSecond();
                if (!$recipient?->hasVerifiedEmail() || !$search || !$search->alerts_enabled
                    || $search->revision !== $this->revision
                    || $search->next_alert_at?->format('Y-m-d H:i:s') !== $this->dueAt
                    || $search->next_alert_at->gt($now)) {
                    return;
                }
                try {
                    $filters = JobSearchFilters::validate($search->filters);
                } catch (ValidationException) {
                    // A catalogue skill/location can disappear; do not broaden an invalid saved search.
                    $search->forceFill(['alerts_enabled' => false, 'next_alert_at' => null,
                        'last_match_count' => null, 'revision' => $search->revision + 1])->saveOrFail();
                    return;
                }
                if (!$filters) {
                    $search->forceFill(['alerts_enabled' => false, 'next_alert_at' => null,
                        'last_match_count' => null, 'revision' => $search->revision + 1])->saveOrFail();
                    return;
                }
                $count = Job::query()->publiclyVisible($now)->filter($filters)
                    ->where('published_at', '>', $search->last_checked_at)->where('published_at', '<=', $now)->count();
                if ($count > 0) {
                    $key = Uuid::uuid5(Uuid::NAMESPACE_URL, 'jobportal:saved-search:'.$this->uniqueId())->toString();
                    $delivery->databaseWithKey($recipient, new SavedSearchAlert($search->id, $count), $key);
                }
                $search->forceFill(['last_checked_at' => $now, 'next_alert_at' => $now->copy()->addDay(),
                    'last_match_count' => $count])->saveOrFail();
            }, 3);
        } catch (Throwable) {
            throw new RuntimeException('Saved search alert processing failed.');
        }
    }

    public function failed(?Throwable $exception): void
    {
        Log::warning('Saved search alert exhausted its attempts.');
    }
}
