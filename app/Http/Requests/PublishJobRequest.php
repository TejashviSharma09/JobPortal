<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PublishJobRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('publish', $this->route('job'));
    }

    public function rules(): array
    {
        return [
            // UI and input contract explicitly use UTC. No scheduled publication.
            'expires_at' => ['nullable', 'date_format:Y-m-d\TH:i', 'after:now'],
        ];
    }
}