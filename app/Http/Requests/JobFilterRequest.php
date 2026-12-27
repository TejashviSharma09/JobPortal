<?php

namespace App\Http\Requests;

use App\Services\JobSearchFilters;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class JobFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $rules = JobSearchFilters::rules();
        if ($this->filled('min_salary')) {
            $rules['max_salary'][] = 'gte:min_salary';
        }
        if ($this->filled('salary_from')) {
            $rules['salary_to'][] = 'gte:salary_from';
        }
        return $rules;
    }

    protected function failedValidation(Validator $validator)
    {
        if ($this->expectsJson()) {
            parent::failedValidation($validator);
        }
        throw new HttpResponseException(redirect()->route('jobs.index')->withErrors($validator));
    }
}
