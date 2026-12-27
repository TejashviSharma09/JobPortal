<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class InterviewSlotRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('reviewCandidate', $this->route('jobApplication'));
    }

    public function rules(): array
    {
        return [
            'starts_at' => ['required', 'string', 'regex:/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}[+-]\d{2}:\d{2}$/D'],
            'timezone' => ['required', 'string', 'max:64', 'timezone'],
            'duration' => ['required', 'integer', 'between:15,180'],
            'location' => ['required', 'string', 'max:500'],
            'revision' => [$this->route('interview') ? 'required' : 'nullable', 'integer', 'between:1,4294967294'],
            'check_only' => ['sometimes', 'accepted'],
        ];
    }
}
