<?php

namespace App\Models;

use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Support\Facades\Storage;

class User extends Authenticatable implements MustVerifyEmail, \Illuminate\Contracts\Translation\HasLocalePreference
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, HasApiTokens;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'phone',
        'bio',
    ];
    // Keep avatar_path out of $fillable because it should be controlled by the application, not user input. 

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'auth_version',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'two_factor_confirmed_at',
        'two_factor_setup_expires_at',
        'two_factor_last_step',
        "avatar_path", 
        "is_platform_admin",
        "locale",
        "timezone",
    ];

    protected static function booted(): void
    {
        static::updating(function (User $user): void {
            if ($user->isDirty('email')) {
                $user->email_verified_at = null;
            }
        });
    }

    // Confirmation, rather than mere possession of a pending secret, enables MFA.
    public function twoFactorEnabled(): bool
    {
        return $this->two_factor_confirmed_at !== null;
    }

    public function preferredLocale(): string
    {
        return \App\Services\Localization::validLocale($this->locale)
            ? $this->locale : \App\Services\Localization::defaultLocale();
    }

    public function socialAccounts(): HasMany
    {
        return $this->hasMany(SocialAccount::class);
    }

    public function candidateProfile(): HasOne
    {
        return $this->hasOne(CandidateProfile::class);
    }

    public function companyMemberships(): HasMany
    {
        return $this->hasMany(CompanyMembership::class);
    }

    public function companies(): BelongsToMany
    {
        return $this->belongsToMany(Company::class, 'company_memberships')
            ->using(CompanyMembership::class)
            ->withPivot("id", 'role', 'status')
            ->withTimestamps();
    }

    public function activeRecruitingCompanies(): BelongsToMany
    {
        return $this->companies()
            // ->wherePivot('status', 'active')
            // ->wherePivotIn('role', CompanyMembership::RECRUITING_ROLES);
            ->wherePivot('status', MembershipStatus::Active->value)
            ->wherePivotIn('role', MembershipRole::recruitingValues());
    }

    public function savedJobs(): HasMany
    {
        return $this->hasMany(SavedJob::class);
    }

    public function resumes(): HasManyThrough
    {
        return $this->hasManyThrough(Resume::class, CandidateProfile::class);
    }

    public function createdJobs(): HasMany
    {
        return $this->hasMany(Job::class, 'created_by');
     }

    // Legacy relationship: retain until company ownership is migrated.
    public function employer() : HasOne {
        return $this->hasOne(Employer::class);
    }

    public function jobApplications() : HasMany {
        return $this->hasMany(JobApplication::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'auth_version' => 'integer',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'immutable_datetime',
            'two_factor_setup_expires_at' => 'immutable_datetime',
            'two_factor_last_step' => 'integer',
            "is_platform_admin" => "boolean",
            'recruitment_digest_enabled' => 'boolean'
        ];
    }

    public function avatarUrl(string $size = "small") : ?string {

        if( !in_array( $size, ['small', 'medium', 'large'], true ) ) {
            throw new \InvalidArgumentException('Invalid avatar size.'); 
        }

        if( !$this->avatar_path ) {
            return null; 
        }

        /*
            storage/app/public/
            └── avatars/
                └── 15/
                    └── 550e8400-e29b-41d4-a716-446655440000/ 
                        ├── small.webp
                        ├── medium.webp
                        └── large.webp
            
            $this->avatar_path DB value ==> (avatars/15/550e8400-e29b-41d4-a716-446655440000) 
            The UUID also helps prevent stale browser caching when the user replaces their avatar. 
        */
        return Storage::disk("public")->url("{$this->avatar_path}/{$size}.webp"); 

    }
}
