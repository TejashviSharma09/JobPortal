<?php

namespace App\Http\Requests;

use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCompanyMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manageRecruiters', $this->route('company'));
    }

    public function rules(): array
    {
        return [
            'role' => ['required', Rule::enum(MembershipRole::class)],
            'status' => ['required', Rule::in([MembershipStatus::Active->value, MembershipStatus::Suspended->value])],
        ];
    }
}