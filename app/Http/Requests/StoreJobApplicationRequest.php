<?php

namespace App\Http\Requests;

use Illuminate\Auth\Access\Response;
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
        return Gate::inspect("apply", $this->route('job'));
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
            'resume_id' => ['nullable', 'required_without:cv', 'prohibits:cv', 'integer', 'min:1'],
            'cv' => [
                'nullable', 'required_without:resume_id', 'prohibits:resume_id', 'file',
                'mimes:pdf', 'extensions:pdf', 'max:2048',
            ],
        ];
    }
}
