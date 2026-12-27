<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RejectJobRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('publish', $this->route('job'));
    }

    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:500'],
            'review_version' => ['required', 'uuid'],
        ];
    }
}
