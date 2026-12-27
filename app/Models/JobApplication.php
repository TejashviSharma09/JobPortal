<?php

namespace App\Models;

use App\Casts\CurrencyCode;
use App\Enums\ApplicationStatus;
use App\Enums\SalaryPeriod;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JobApplication extends Model
{
    /** @use HasFactory<\Database\Factories\JobApplicationFactory> */
    use HasFactory;

    // protected $fillable = ["user_id", "job_id", "expected_salary", "cv_path"];
    protected $fillable = ['expected_salary'];

    protected $attributes = ['status' => 'applied'];

    protected $hidden = ['cv_path', 'recruiterNotes', 'recruiter_notes', 'evaluations', 'interviews'];

    protected function casts(): array
    {
        return [
            'status' => ApplicationStatus::class,
            'withdrawn_at' => 'immutable_datetime',
            'expected_salary' => 'integer',
            'expected_salary_amount' => 'decimal:2',
            'expected_salary_currency' => CurrencyCode::class,
            'expected_salary_period' => SalaryPeriod::class,
        ];
    }

    public function compensationLabel(): string
    {
        $values = $this->getAttributes();
        $amount = $values['expected_salary_amount'] ?? null;
        $currency = $values['expected_salary_currency'] ?? null;
        $period = $values['expected_salary_period'] ?? null;
        if (is_numeric($amount) && $amount >= 0
            && is_string($currency) && preg_match('/^[A-Z]{3}$/D', $currency)
            && is_string($period) && SalaryPeriod::tryFrom($period)) {
            return \App\Services\Localization::money($currency, $amount).' / '. __($period);
        }

        return \App\Services\Localization::number($this->expected_salary).' ('.__('legacy units unspecified').')';
    }
    
    public function interviews(): HasMany
    {
        return $this->hasMany(Interview::class);
    }

    public function recruiterNotes(): HasMany
    {
        return $this->hasMany(ApplicationNote::class);
    }

    public function evaluations(): HasMany
    {
        return $this->hasMany(ApplicationEvaluation::class);
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(ApplicationStatusHistory::class);
    }

    public function resume(): BelongsTo
    {
        return $this->belongsTo(Resume::class);
    }

    public function job() : BelongsTo {
        return $this->belongsTo(Job::class)->withTrashed();
    }

    public function user() : BelongsTo {
        return $this->belongsTo(User::class);
    }
}
