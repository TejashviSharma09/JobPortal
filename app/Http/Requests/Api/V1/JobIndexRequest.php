<?php

namespace App\Http\Requests\Api\V1;

use App\Services\JobSearchFilters;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

class JobIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function validationData(): array
    {
        return $this->query();
    }

    public function rules(): array
    {
        $rules = JobSearchFilters::rules();
        if ($this->query('min_salary') !== null && $this->query('min_salary') !== '') {
            $rules['max_salary'][] = 'gte:min_salary';
        }
        if ($this->query('salary_from') !== null && $this->query('salary_from') !== '') {
            $rules['salary_to'][] = 'gte:salary_from';
        }

        return $rules + [
            'page' => ['sometimes', 'required', 'integer', 'min:1', 'max:2147483647'],
            'per_page' => ['sometimes', 'required', 'integer', 'min:1', 'max:50'],
            'sort' => ['sometimes', 'required', 'string', Rule::in(['newest', 'oldest', 'title'])],
        ];
    }

    public function filters(): array
    {
        return JobSearchFilters::normalize(Arr::except($this->validated(), ['page', 'per_page', 'sort']));
    }
}
