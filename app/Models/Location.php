<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use InvalidArgumentException;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Location extends Model
{
    use HasFactory; 
    
    protected $fillable = ['country_code', 'region', 'city'];

    protected function countryCode(): Attribute
    {
        return Attribute::make(
            set: function (string $value): string {
                $code = strtoupper(trim($value));

                if (preg_match('/^[A-Z]{2}$/D', $code) !== 1) {
                    throw new InvalidArgumentException('Country must be a two-letter code.');
                }

                return $code;
            },
        );
    }

    protected function displayName(): Attribute
    {
        return Attribute::make(
            get: fn () => implode(', ', array_filter([
                $this->city, $this->region, $this->country_code,
            ], fn ($part) => $part !== null && $part !== '')),
        );
    }

    public function jobs(): HasMany
    {
        return $this->hasMany(Job::class);
    }

    public function candidateProfiles(): HasMany
    {
        return $this->hasMany(CandidateProfile::class);
    }
}