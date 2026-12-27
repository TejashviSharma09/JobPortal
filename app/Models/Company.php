<?php

namespace App\Models;

use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Company extends Model
{
    use HasFactory; 
    
    protected $fillable = ['name', 'slug', 'website', 'description'];

    protected function casts(): array
    {
        return ['verified_at' => 'immutable_datetime', 'verification_revision' => 'integer'];
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(CompanyInvitation::class);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(CompanyMembership::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'company_memberships')
            ->using(CompanyMembership::class)
            ->withPivot("id", 'role', 'status')
            ->withTimestamps();
    }

     public function activeRecruiters(): BelongsToMany
    {
        return $this->users()
            // ->wherePivot('status', 'active')
            // ->wherePivotIn('role', CompanyMembership::RECRUITING_ROLES);
            ->wherePivot('status', MembershipStatus::Active->value)
            ->wherePivotIn('role', MembershipRole::recruitingValues());
    }

    public function jobApplications(): HasManyThrough
    {
        // Keep applications to archived jobs visible in recruitment history.
        return $this->hasManyThrough(JobApplication::class, Job::class)
            ->withTrashedParents()
            ->where(function ($query) {
                $query->whereNull('job_listings.employer_id')
                    ->orWhereExists(function ($legacy) {
                        $legacy->selectRaw('1')->from('employers')
                            ->whereColumn('employers.id', 'job_listings.employer_id')
                            ->whereColumn('employers.company_id', 'job_listings.company_id');
                    });
            });
     }

    public function jobs(): HasMany
    {
        return $this->hasMany(Job::class);
    }
}