<?php

namespace App\Services;

use App\Models\AuditEntry;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use LogicException;
use RuntimeException;

final class AuditTrail
{
    // Audited mutations and their audit row commit or roll back together.
    // Metadata is constructed by trusted callers, never copied from requests.
    public static function record(?User $actor, ?int $companyId, string $action, string $subjectType, int|string $subjectId, array $metadata = [], string $visibility = 'company'): void
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('Audit writes require the business transaction.');
        }
        $entry = new AuditEntry;
        if (!$entry->forceFill([
            'company_id' => $companyId, 'actor_id' => $actor?->id,
            'visibility' => $visibility, 'action' => $action, 'subject_type' => $subjectType,
            'subject_id' => (string) $subjectId, 'metadata' => $metadata ?: null, 'occurred_at' => now(),
        ])->saveOrFail()) {
            throw new RuntimeException('Could not persist audit entry.');
        }
    }
}
