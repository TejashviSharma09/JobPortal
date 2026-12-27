<?php

namespace App\Http\Requests;

use App\Enums\ApplicationStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BulkApplicationStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        $job = $this->route('job');

        return !$job->trashed() && $this->user()->can('viewApplications', $job);
    }

    public function rules(): array
    {
        return [
            'applications' => ['required', 'array', 'min:1', 'max:50'],
            'applications.*' => ['required', Rule::enum(ApplicationStatus::class)],
            'status' => ['required', Rule::enum(ApplicationStatus::class)->only(ApplicationStatus::bulkTargets())],
            'confirmed' => ['accepted'],
        ];
    }
}
