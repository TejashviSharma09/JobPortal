<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;

class CandidateSearchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('viewRecruitment', $this->route('company'));
    }

    protected function failedValidation(Validator $validator)
    {
        if ($this->expectsJson()) {
            parent::failedValidation($validator);
        }
        throw new HttpResponseException(redirect()->route('recruiter-candidates.index', $this->route('company'))->withErrors($validator));
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'location_id' => ['nullable', 'integer', 'exists:locations,id'],
            'min_months' => ['nullable', 'integer', 'between:0,720'],
            'max_months' => ['nullable', 'integer', 'between:0,720', ...($this->filled('min_months') ? ['gte:min_months'] : [])],
            'location' => ['nullable', 'string', 'max:100'],
            'skill_name' => ['nullable', 'string', 'max:100'],
            'skills' => ['nullable', 'array', 'max:10'],
            'skills.*' => ['required', 'integer', 'distinct', 'exists:skills,id'],
        ];
    }
}
