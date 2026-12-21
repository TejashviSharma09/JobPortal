<?php

namespace App\Http\Requests;

use App\Enums\ExperienceLevel;
use App\Models\Job;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;

class JobFilterRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            "search" => [
                "nullable", "string", "max:200"
            ], 
            "min_salary" => [
                "nullable", "integer", "min:0", "max:4294967295"
            ], 
            "max_salary" => [
                "nullable", "integer", "min:0", "max:4294967295", 
                Rule::when($this->filled("min_salary"), ["gte:min_salary"])
            ], 
            "experience" => [
                "nullable", "string", Rule::enum(ExperienceLevel::class)
            ], 
            "category" => [
                "nullable", "string", Rule::in(Job::$categories)
            ]
        ];
    }

    protected function failedValidation(Validator $validator) {
        if ($this->expectsJson()) {
            parent::failedValidation($validator);
        }

        throw new HttpResponseException(
            redirect()->route('jobs.index')
                ->withErrors($validator)
        );
    }
}
