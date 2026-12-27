<?php

namespace App\Models;

use App\Casts\CurrencyCode;
use App\Enums\EmploymentType;
use App\Enums\ExperienceLevel;
use App\Enums\JobStatus;
use Carbon\CarbonInterface;
use App\Enums\SalaryPeriod;
use App\Enums\WorkArrangement;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Laravel\Scout\Searchable;
use Laravel\Scout\Attributes\SearchUsingFullText;
// use Illuminate\Database\Query\Builder as QueryBuilder;

class Job extends Model
{
    /** @use HasFactory<\Database\Factories\JobFactory> */
    
    use HasFactory, SoftDeletes, Searchable;

    protected $table = 'job_listings';

    protected $attributes = ['status' => 'draft'];

    protected $hidden = ['moderation_reason', 'moderated_by'];

    protected $fillable = ["title", "location", "salary", "description", "experience", "category"];

    public static array $categories = ["IT", "Finance", "Sales", "Marketing"]; 
    // public static array $experience = ["entry", "intermediate", "senior"]; 

    protected function casts(): array
    {
        return [
            'experience' => ExperienceLevel::class,
            'status' => JobStatus::class,
            'moderation_blocked_at' => 'immutable_datetime',
            'moderation_revision' => 'integer',
            'submitted_at' => 'immutable_datetime',
            'reviewed_at' => 'immutable_datetime',
            'scheduled_publish_at' => 'immutable_datetime',
            'published_at' => 'immutable_datetime',
            'featured_until' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'salary' => 'integer',
            'salary_min' => 'decimal:2',
            'salary_max' => 'decimal:2',
            'currency' => CurrencyCode::class,
            'salary_period' => SalaryPeriod::class,
            'employment_type' => EmploymentType::class,
            'work_arrangement' => WorkArrangement::class,
        ];
    }

    public function searchableAs(): string
    {
        return config('scout.prefix').'jobs_public';
    }

    #[SearchUsingFullText(['title', 'description'])]
    public function toSearchableArray(): array
    {
        // Prevent manual import of private content. A blank model is used by
        // Scout's database engine to discover columns.
        if ($this->exists && !$this->shouldBeSearchable()) {
            return [];
        }

        return ['id' => $this->id, 'title' => $this->title, 'description' => $this->description];
    }

    public function shouldBeSearchable(): bool
    {
        return $this->exists && static::query()->publiclyVisible()->whereKey($this->id)->exists();
    }

    public function newScoutQuery(\Laravel\Scout\Builder $builder): Builder
    {
        return static::query()->publiclyVisible();
    }

    protected function makeAllSearchableUsing(Builder $query): Builder
    {
        return $query->publiclyVisible();
    }

    public function skills(): BelongsToMany
    {
        return $this->belongsToMany(Skill::class, 'job_skills', 'job_id', 'skill_id')->withTimestamps();
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function categoryRecord(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    public function locationRecord(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'location_id');
    }

    public function employer() : BelongsTo {
        return $this->belongsTo(Employer::class);
    }

    public function jobApplications() : HasMany {
        return $this->hasMany(JobApplication::class);
    }

    /*
    // defining local query scope for job filtering 
    public function scopeFilter( Builder|QueryBuilder $query, $filters ) : Builder|QueryBuilder {
        return 
            $query
            // ->when($filters["search"] ?? null, function($query, $search){
            ->when(isset($filters["search"]), function($query) use ($filters) {
                $search = $filters["search"]; 
                $query->where(function($query) use ($search) {
                    $query
                    // ->where("title", "like", "%".$search."%")
                    ->where("title", "like", "%{$search}%")
                    ->orWhere("description", "like", "%".$search."%")
                    ->orWhereHas("employer", function ($query) use ($search){
                        $query->where("company_name", "like", "%".$search."%"); 
                    });
                }); 
            })
            // ->when($filters["min_salary"] ?? null, function($query, $minSalary) {
            ->when(isset($filters["min_salary"]), fn($query) => 
                $query->where("salary", ">=", $filters["min_salary"]) 
            )
            // ->when($filters["max_salary"] ?? null, function($query, $maxSalary) {
            ->when(isset($filters["max_salary"]), function($query) use ($filters) {
                $query->where("salary", "<=", $filters["max_salary"]);
            })->when($filters["experience"] ?? null, function($query, $experience) {
                $query->where("experience", $experience);
            })->when($filters["category"] ?? null, function($query, $category) {
                $query->where("category", $category);
            });
    } 
    */

    // Company-only jobs are valid; retained legacy links must agree with the approved mapping.
    public function scopeTenantResolved(Builder $query): Builder
    {
        return $query->whereNotNull('job_listings.company_id')
            ->where(function (Builder $query) {
                $query->whereNull('job_listings.employer_id')
                    ->orWhereHas('employer', fn (Builder $employer) =>
                        $employer->whereColumn('employers.company_id', 'job_listings.company_id'));
            });
    }

    // Explicit scope rather than a global scope: private recruitment/history
    // queries must still see draft, closed, expired and archived listings.
    public function scopePubliclyVisible(Builder $query, ?CarbonInterface $at = null): Builder
    {
        $at ??= now();

        return $query->tenantResolved()
            ->whereNull('job_listings.deleted_at')
            ->whereNull('job_listings.moderation_blocked_at')
            ->where('job_listings.status', JobStatus::Published->value)
            ->whereNotNull('job_listings.published_at')
            ->where('job_listings.published_at', '<=', $at)
            ->whereNull('job_listings.closed_at')
            ->where(function (Builder $expiry) use ($at) {
                $expiry->whereNull('job_listings.expires_at')
                    ->orWhere('job_listings.expires_at', '>', $at);
            });
    }

    // Expiry is effective immediately without queue/scheduler execution.
    public function effectiveStatus(?CarbonInterface $at = null): JobStatus
    {
        if (in_array($this->status, [JobStatus::Published, JobStatus::Scheduled], true) && $this->expires_at
            && $this->expires_at->lte($at ?? now())) {
            return JobStatus::Expired;
        }

        return $this->status;
    }

    // Match effectiveStatus(), including expiry that has not been persisted.
    public function scopeForEffectiveStatus(Builder $query, JobStatus $status, ?CarbonInterface $at = null): Builder
    {
        $at ??= now();

        return match ($status) {
            JobStatus::Expired => $query->where(function (Builder $query) use ($at) {
                $query->where('job_listings.status', JobStatus::Expired->value)
                    ->orWhere(fn (Builder $published) => $published
                        ->whereIn('job_listings.status', [JobStatus::Published->value, JobStatus::Scheduled->value])
                        ->where('job_listings.expires_at', '<=', $at));
            }),
            JobStatus::Published, JobStatus::Scheduled => $query->where('job_listings.status', $status->value)
                ->where(fn (Builder $expiry) => $expiry->whereNull('job_listings.expires_at')
                    ->orWhere('job_listings.expires_at', '>', $at)),
            default => $query->where('job_listings.status', $status->value),
        };
    }

    // Only fields needed by the shared job card and legacy employer policies.
    public function scopeCardColumns(Builder $query): Builder
    {
        return $query->select([
            'job_listings.id', 'job_listings.employer_id', 'job_listings.company_id', 'job_listings.created_by',
            'job_listings.title', 'job_listings.location', 'job_listings.salary',
            'job_listings.experience', 'job_listings.category', 'job_listings.category_id',
            'job_listings.location_id', 'job_listings.salary_min', 'job_listings.salary_max',
            'job_listings.currency', 'job_listings.salary_period', 'job_listings.work_arrangement', 'job_listings.employment_type',
            'job_listings.created_at', 'job_listings.deleted_at', 'job_listings.featured_until',
            'job_listings.moderation_blocked_at', 'job_listings.status', 'job_listings.published_at', 'job_listings.closed_at', 'job_listings.expires_at',
        ]);
    }

    public function hasStructuredSalaryData(): bool
    {
        foreach (['salary_min', 'salary_max', 'currency', 'salary_period'] as $field) {
            if (($this->getAttributes()[$field] ?? null) !== null) {
                return true;
            }
        }

        return false;
    }

    public function compensationLabel(): string
    {
        $values = $this->getAttributes();
        $min = $values['salary_min'] ?? null;
        $max = $values['salary_max'] ?? null;
        $currency = $values['currency'] ?? null;
        $period = $values['salary_period'] ?? null;

        if (is_numeric($min) && is_numeric($max) && $min >= 0 && $max >= $min
            && is_string($currency) && preg_match('/^[A-Z]{3}$/D', $currency)
            && is_string($period) && SalaryPeriod::tryFrom($period)) {
            $range = \App\Services\Localization::number($min, 2);
            if ((float) $max !== (float) $min) {
                $range .= ' – '.\App\Services\Localization::number($max, 2);
            }

            return $currency.' '.$range.' / '. __($period);
        }

        return \App\Services\Localization::number($this->salary).' ('.__('legacy units unspecified').')';
    }

    public function scopeForExperience(Builder $query, ExperienceLevel|string $level): Builder
    {
        return $query->where('job_listings.experience', $level instanceof ExperienceLevel ? $level->value : ExperienceLevel::from($level)->value);
    }

    public function scopeFilter(Builder $query, array $filters): Builder
    {
        return $query
            ->when(isset($filters['search']), function (Builder $query) use ($filters) {
                $search = $filters['search'];

                $query->where(function (Builder $query) use ($search) {
                    $query->where('title', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%")
                        ->orWhereHas('company', fn (Builder $employer) =>
                            $employer->where('name', 'like', "%{$search}%"));
                });
            })
            ->when(isset($filters['min_salary']) || isset($filters['max_salary']), fn (Builder $query) =>
                $query->whereNull('salary_min')->whereNull('salary_max')->whereNull('currency')->whereNull('salary_period'))
            ->when(isset($filters['min_salary']), fn (Builder $query) =>
                $query->where('salary', '>=', $filters['min_salary']))
            ->when(isset($filters['max_salary']), fn (Builder $query) =>
                $query->where('salary', '<=', $filters['max_salary']))
            ->when(isset($filters['currency'], $filters['salary_period']), fn (Builder $query) =>
                $query->where('job_listings.currency', $filters['currency'])
                    ->where('job_listings.salary_period', $filters['salary_period'])
                    ->whereNotNull('job_listings.salary_min')->whereNotNull('job_listings.salary_max')
                    ->whereColumn('job_listings.salary_max', '>=', 'job_listings.salary_min'))
            // Structured salary ranges overlap the requested range; no FX or period conversion.
            ->when(isset($filters['salary_from']), fn (Builder $query) => $query->where('job_listings.salary_max', '>=', $filters['salary_from']))
            ->when(isset($filters['salary_to']), fn (Builder $query) => $query->where('job_listings.salary_min', '<=', $filters['salary_to']))
            ->when($filters['location_id'] ?? null, fn (Builder $query, $id) => $query->where('job_listings.location_id', $id))
            ->when($filters['location'] ?? null, fn (Builder $query, $location) =>
                $query->where(fn (Builder $q) => $q->whereHas('locationRecord', fn (Builder $record) =>
                    $record->where(fn (Builder $parts) => $parts->where('city', 'like', "%{$location}%")
                        ->orWhere('region', 'like', "%{$location}%")->orWhere('country_code', 'like', "%{$location}%")))
                    ->orWhere(fn (Builder $legacy) => $legacy->whereNull('job_listings.location_id')->where('job_listings.location', 'like', "%{$location}%"))))
            ->when($filters['work_arrangement'] ?? null, fn (Builder $query, $value) => $query->where('job_listings.work_arrangement', $value))
            ->when($filters['employment_type'] ?? null, fn (Builder $query, $value) => $query->where('job_listings.employment_type', $value))
            ->when($filters['skill_name'] ?? null, fn (Builder $query, $name) =>
                $query->whereHas('skills', fn (Builder $skill) => $skill->where('skills.name', 'like', "%{$name}%")))
            ->when(!empty($filters['skills']), function (Builder $query) use ($filters) {
                // Each requested skill must be present (AND semantics).
                foreach ($filters['skills'] as $skillId) {
                    $query->whereHas('skills', fn (Builder $skill) => $skill->where('skills.id', $skillId));
                }
            })
            ->when($filters['experience'] ?? null, fn (Builder $query, $level) =>
                $query->forExperience($level))
            ->when($filters['category'] ?? null, fn (Builder $query, $category) =>
                $query->where(function (Builder $q) use ($category) {
                    $q->whereHas('categoryRecord', fn (Builder $record) => $record->where('name', $category))
                        ->orWhere(fn (Builder $legacy) => $legacy->whereNull('category_id')->where('category', $category));
                }));
    }

    public function hasUserApplied( User|int $user ) : bool {
        
        /*
        Breakdown  
        $this->where('id', $this->id) ==> Its gets the a job based on the ID of the current job model 
        */
        // return $this->where('id', $this->id)
        //     ->whereHas(
        //         'jobApplications', 
        //         fn($query) => $query->where('user_id', '=', $user->id ?? $user)
        //     )->exists(); 
        // we run ->exists() and not ->get() to return a bool type 

        return $this->jobApplications()
            ->where('user_id', $user instanceof User ? $user->getKey() : $user)
            ->exists();
    }

}
