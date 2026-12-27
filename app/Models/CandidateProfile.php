<?php
namespace App\Models;

use App\Enums\CandidateVisibility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CandidateProfile extends Model
{
    use HasFactory; 
    
    protected $fillable = ['headline', 'location_id', 'experience_months', 'visibility'];

    protected $attributes = ['visibility' => 'private'];

    protected $hidden = ['recommendations_enabled', 'recommendations_generated_at', 'recommendations_signature'];

    protected function casts(): array
    {
        return [
            'experience_months' => 'integer',
            'recommendations_enabled' => 'boolean',
            'recommendations_generated_at' => 'immutable_datetime',
            'visibility' => CandidateVisibility::class,
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function skills(): BelongsToMany
    {
        return $this->belongsToMany(Skill::class, 'candidate_skills')
            ->withTimestamps();
    }

    // Use this scope for recruiter-facing queries, never for owner editing.
    public function scopeDiscoverable(Builder $query): Builder
    {
        return $query->where('candidate_profiles.visibility', CandidateVisibility::Recruiters->value)
            ->whereHas('user', fn (Builder $user) => $user->whereNotNull('email_verified_at'));
    }

    public function educations(): HasMany
    {
        return $this->hasMany(CandidateEducation::class)->orderByDesc('started_on')->orderByDesc('id');
    }

    public function workExperiences(): HasMany
    {
        return $this->hasMany(CandidateWorkExperience::class)->orderByDesc('started_on')->orderByDesc('id');
    }

    public function resumes(): HasMany
    {
        return $this->hasMany(Resume::class);
    }
}