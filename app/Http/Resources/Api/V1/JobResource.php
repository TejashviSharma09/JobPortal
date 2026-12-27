<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class JobResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $company = $this->company;
        $category = $this->categoryRecord;
        $location = $this->locationRecord;

        // Explicit public allowlist: never serialize a raw model or relationship.
        return [
            'id' => $this->id,
            'title' => $this->title,
            'company' => $company ? ['id' => $company->id, 'name' => $company->name] : null,
            'category' => [
                'id' => $category?->id,
                'name' => $category?->name ?? $this->category,
            ],
            'location' => [
                'id' => $location?->id,
                'city' => $location?->city,
                'region' => $location?->region,
                'country_code' => $location?->country_code,
                'legacy_label' => $location ? null : $this->location,
            ],
            'experience' => $this->experience?->value,
            'employment_type' => $this->employment_type?->value,
            'work_arrangement' => $this->work_arrangement?->value,
            'salary' => [
                'min' => $this->salary_min,
                'max' => $this->salary_max,
                'currency' => $this->currency,
                'period' => $this->salary_period?->value,
                'legacy_amount' => $this->resource->hasStructuredSalaryData() ? null : $this->salary,
            ],
            'published_at' => $this->published_at?->toISOString(),
            'expires_at' => $this->expires_at?->toISOString(),
            'links' => [
                'self' => route('api.v1.jobs.show', ['job' => $this->id]),
            ],
        ];
    }
}
