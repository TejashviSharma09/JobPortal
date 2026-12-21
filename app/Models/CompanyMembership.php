<?php

namespace App\Models;

use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use Illuminate\Database\Eloquent\Builder;

use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompanyMembership extends Pivot
 {
    protected $table = 'company_memberships';

    protected $fillable = ["role", "status"];

    public $incrementing = true;

    // public const RECRUITING_ROLES = ['owner', 'admin', 'recruiter'];

    protected function casts(): array
    {
        return [
            'role' => MembershipRole::class,
            'status' => MembershipStatus::class,
        ];
    }

    public function scopeRecruiting(Builder $query): Builder
    {
        return $query
            ->where('company_memberships.status', MembershipStatus::Active->value)
            ->whereIn('company_memberships.role', MembershipRole::recruitingValues());
    }

    public function canRecruit(): bool
    {
        // return $this->status === 'active'
            // && in_array($this->role, self::RECRUITING_ROLES, true);
        return $this->status === MembershipStatus::Active
            && ($this->role?->canRecruit() ?? false);
            
    }

    // IDs are guarded. Only trusted, authorized code may fill role/status.
    protected $guarded = ['*'];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}