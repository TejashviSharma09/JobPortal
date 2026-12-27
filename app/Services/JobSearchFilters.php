<?php

namespace App\Services;

use App\Enums\EmploymentType;
use App\Enums\ExperienceLevel;
use App\Enums\SalaryPeriod;
use App\Enums\WorkArrangement;
use App\Models\Job;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class JobSearchFilters
{
    // One allowlist shared by public searches, saved searches and background jobs.
    public static function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:200'],
            'min_salary' => ['nullable', 'integer', 'min:0', 'max:4294967295', 'prohibits:salary_from,salary_to,currency,salary_period'],
            'max_salary' => ['nullable', 'integer', 'min:0', 'max:4294967295', 'prohibits:salary_from,salary_to,currency,salary_period'],
            'salary_from' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999999.99'],
            'salary_to' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999999.99'],
            'currency' => ['nullable', 'required_with:salary_from,salary_to,salary_period', 'string', 'regex:/^[A-Za-z]{3}$/D'],
            'salary_period' => ['nullable', 'required_with:salary_from,salary_to,currency', Rule::enum(SalaryPeriod::class)],
            'experience' => ['nullable', Rule::enum(ExperienceLevel::class)],
            'category' => ['nullable', 'string', Rule::in(Job::$categories)],
            'location_id' => ['nullable', 'integer', 'min:1', 'exists:locations,id'],
            'location' => ['nullable', 'string', 'max:100'],
            'work_arrangement' => ['nullable', Rule::enum(WorkArrangement::class)],
            'employment_type' => ['nullable', Rule::enum(EmploymentType::class)],
            'skill_name' => ['nullable', 'string', 'max:100'],
            'skills' => ['nullable', 'array', 'max:10'],
            'skills.*' => ['required', 'integer', 'distinct', 'min:1', 'exists:skills,id'],
        ];
    }

    public static function validate(array $input): array
    {
        $rules = self::rules();
        if (isset($input['min_salary']) && $input['min_salary'] !== '') {
            $rules['max_salary'][] = 'gte:min_salary';
        }
        if (isset($input['salary_from']) && $input['salary_from'] !== '') {
            $rules['salary_to'][] = 'gte:salary_from';
        }
        return self::normalize(Validator::make($input, $rules)->validate());
    }

    public static function normalize(array $filters): array
    {
        $filters = array_filter($filters, fn ($value) => $value !== null && $value !== '' && $value !== []);
        if (isset($filters['currency'])) {
            $filters['currency'] = strtoupper($filters['currency']);
        }
        if (isset($filters['skills'])) {
            $filters['skills'] = array_values(array_map('intval', $filters['skills']));
            sort($filters['skills']);
        }

        return $filters;
    }
}
