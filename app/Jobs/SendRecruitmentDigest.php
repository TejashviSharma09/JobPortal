<?php

namespace App\Jobs;

use App\Models\Company;
use App\Models\User;
use App\Notifications\DailyRecruitmentDigest;
use App\Services\RecruitmentNotificationDelivery;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Ramsey\Uuid\Uuid;
use RuntimeException;
use Throwable;

class SendRecruitmentDigest implements ShouldQueue, ShouldBeUnique
{
    use Queueable;

    public int $tries = 5;
    public int $timeout = 60;
    public int $uniqueFor = 3600;

    public function __construct(public readonly int $companyId, public readonly int $recipientId, public readonly string $day) {}

    public function uniqueId(): string
    {
        return "{$this->companyId}:{$this->recipientId}:{$this->day}";
    }

    public function uniqueVia(): Repository
    {
        return Cache::store(config('recruitment.coordination_store'));
    }

    public function tags(): array
    {
        return ['recruitment', 'notifications', 'daily-digest'];
    }

    public function backoff(): array
    {
        return [15, 60, 120, 180];
    }

    public function handle(RecruitmentNotificationDelivery $delivery): void
    {
        try {
            $recipient = User::find($this->recipientId);
            $company = Company::find($this->companyId);
            if (!$recipient || !$company || !$recipient->recruitment_digest_enabled
                || !Gate::forUser($recipient)->allows('viewRecruitment', $company)) {
                return;
            }

            $start = CarbonImmutable::createFromFormat('!Y-m-d', $this->day, 'UTC');
            $count = $company->jobApplications()->where('job_applications.created_at', '>=', $start)
                ->where('job_applications.created_at', '<', $start->addDay())->count();
            // Fresh authorization and preferences after the aggregate read.
            $recipient = User::find($this->recipientId);
            if (!$recipient || !$recipient->recruitment_digest_enabled
                || !Gate::forUser($recipient)->allows('viewRecruitment', $company)) {
                return;
            }
            $key = Uuid::uuid5(Uuid::NAMESPACE_URL, 'jobportal:digest:'.$this->uniqueId())->toString();
            $delivery->databaseWithKey($recipient, new DailyRecruitmentDigest($this->companyId, $this->day, $count), $key);
        } catch (Throwable) {
            throw new RuntimeException('Recruitment digest delivery failed.');
        }
    }

    public function failed(?Throwable $exception): void
    {
        Log::warning('Recruitment digest exhausted its attempts.');
    }
}
