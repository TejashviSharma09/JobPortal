<?php

namespace App\Http\Requests;

use App\Enums\EvaluationRecommendation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveApplicationEvaluationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('reviewCandidate', $this->route('jobApplication'));
    }

    public function rules(): array
    {
        return [
            'technical_score' => ['required', 'integer', 'between:1,5'],
            'experience_score' => ['required', 'integer', 'between:1,5'],
            'communication_score' => ['required', 'integer', 'between:1,5'],
            'recommendation' => ['required', Rule::enum(EvaluationRecommendation::class)],
            'summary' => ['nullable', 'string', 'max:2000'],
            'revision' => ['required', 'integer', 'min:0', 'max:4294967294'],
        ];
    }
}
