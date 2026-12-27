<?php

namespace App\Http\Requests;

use App\Enums\CandidateVisibility;
use Illuminate\Validation\Rule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateCandidateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasVerifiedEmail() ?? false;
    }

    public function rules(): array
    {
        return [
            'visibility' => ['sometimes', 'required', Rule::enum(CandidateVisibility::class)],
            'headline' => ['nullable', 'string', 'max:255'],
            'location_id' => ['nullable', 'integer', 'exists:locations,id'],
            'experience_months' => ['nullable', 'integer', 'min:0', 'max:720'],
            'skills_present' => ['sometimes', 'accepted'],
            'skills' => ['sometimes', 'array', 'max:50'],
            'skills.*' => ['required', 'integer', 'distinct', 'exists:skills,id'],
        ];
    }
}