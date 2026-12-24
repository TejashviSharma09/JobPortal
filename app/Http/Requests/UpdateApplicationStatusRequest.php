<?php

namespace App\Http\Requests;

use App\Enums\ApplicationStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateApplicationStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('transitionStatus', $this->route('jobApplication'));
    }

    public function rules(): array
    {
        return [
            'expected_status' => ['required', Rule::enum(ApplicationStatus::class)],
            'status' => ['required', Rule::enum(ApplicationStatus::class)],
        ];
    }
}
