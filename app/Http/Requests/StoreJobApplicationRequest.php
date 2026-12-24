<?php

namespace App\Http\Requests;

use App\Enums\SalaryPeriod;
use Illuminate\Auth\Access\Response;
use Illuminate\Validation\Rule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StoreJobApplicationRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): Response
    {
        return Gate::inspect("submitApplication", $this->route('job'));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'expected_salary' => [
                'required', 'integer',
                'min:1', 'max:1000000',
            ],
            'expected_salary_currency' => ['nullable', 'required_with:expected_salary_period', 'string', 'regex:/^[A-Za-z]{3}$/D'],
            'expected_salary_period' => ['nullable', 'required_with:expected_salary_currency', Rule::enum(SalaryPeriod::class)],
            'resume_id' => ['nullable', 'required_without:cv', 'prohibits:cv', 'integer', 'min:1'],
            'cv' => [
                'nullable', 'required_without:resume_id', 'prohibits:resume_id', 'file',
                'mimes:pdf', 'extensions:pdf', 'max:2048',
            ],
        ];
    }
}
