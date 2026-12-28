<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class InterviewOutcomeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('reviewCandidate', $this->route('jobApplication'));
    }

    public function rules(): array
    {
        return ['revision' => ['required', 'integer', 'between:1,4294967294']] +
            ($this->routeIs('interviews.complete', 'api.v1.spa.interviews.complete')
            ? ['rating' => ['required', 'integer', 'between:1,5'], 'feedback' => ['required', 'string', 'max:4000']]
            : ['reason' => ['required', 'string', 'max:500']]);
    }
}
