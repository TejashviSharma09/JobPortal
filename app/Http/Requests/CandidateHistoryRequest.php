<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CandidateHistoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasVerifiedEmail() ?? false;
    }

    public function rules(): array
    {
        $fields = $this->route('kind') === 'education'
            ? ['institution', 'qualification'] : ['employer', 'title'];

        return [
            $fields[0] => ['required', 'string', 'max:255'],
            $fields[1] => ['required', 'string', 'max:255'],
            'started_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before_or_equal:today'],
            'ended_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:started_on', 'before_or_equal:today'],
        ];
    }
}
