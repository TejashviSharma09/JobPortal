<?php

namespace App\Http\Requests;

use App\Enums\MembershipRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCompanyMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manageRecruiters', $this->route('company'));
    }

    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            'role' => ['required', Rule::enum(MembershipRole::class)],
            'confirmed' => ['accepted'],
        ];
    }
}