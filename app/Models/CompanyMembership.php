<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompanyMembership extends Pivot
 {
    protected $table = 'company_memberships';

    protected $fillable = ["role", "status"];

    public $incrementing = true;

    public const RECRUITING_ROLES = ['owner', 'admin', 'recruiter'];

    public function canRecruit(): bool
    {
        return $this->status === 'active'
            && in_array($this->role, self::RECRUITING_ROLES, true);
    }

    // Identity, role and status must be assigned by trusted application code.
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