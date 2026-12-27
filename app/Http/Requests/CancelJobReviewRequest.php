<?php

namespace App\Http\Requests;

use App\Enums\JobStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CancelJobReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('submitForApproval', $this->route('job'));
    }

    public function rules(): array
    {
        return [
            'expected_status' => ['required', Rule::in([JobStatus::PendingApproval->value, JobStatus::Scheduled->value])],
            'review_version' => ['required', 'uuid'],
        ];
    }
}
