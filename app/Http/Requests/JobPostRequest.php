<?php

namespace App\Http\Requests;

use App\Enums\ExperienceLevel;
use App\Enums\EmploymentType;
use App\Enums\WorkArrangement;
use App\Enums\SalaryPeriod;
use App\Models\Company;
use App\Models\Job;
// use Illuminate\Contracts\Validation\ValidationRule;
use App\Services\CompanyRecruitmentQueries;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Auth\Access\Response;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Gate;

class JobPostRequest extends FormRequest
{
    private ?Company $company = null;

    /**
     * Determine if the user is authorized to make this request.
     */
    // public function authorize(): bool
    public function authorize(): Response
    {
        if ($this->isMethod('POST')) {
            $this->company = app(CompanyRecruitmentQueries::class)->selectCompany($this->user(), $this->input('company_id'));

            return $this->company
                ? Gate::inspect('create', [Job::class, $this->company])
                : Response::deny('Select an authorized company first.');
        }

        $job = $this->route('employer_job_post');
        if ($this->has('company_id') && (!is_scalar($this->input('company_id'))
            || (string) $this->input('company_id') !== (string) $job->company_id)) {
            return Response::deny('Job ownership cannot be changed.');
        }

        return Gate::inspect('update', $job);
    }

    public function selectedCompany(): Company
     {
        abort_unless($this->company, 403);

        return $this->company;
    }
    
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'location' => ['nullable', 'required_without:location_id', 'string', 'max:255'],
            'location_id' => ['nullable', 'integer', 'exists:locations,id'],
            'salary' => ['required', 'integer', 'min:5000', 'max:4294967295'],
            'currency' => ['nullable', 'required_with:salary_period,salary_max', 'string', 'regex:/^[A-Za-z]{3}$/D'],
            'salary_period' => ['nullable', 'required_with:currency,salary_max', Rule::enum(SalaryPeriod::class)],
            'salary_max' => ['nullable', 'numeric', 'decimal:0,2', 'gte:salary', 'max:999999999999.99'],
            'description' => ['required', 'string', 'max:10000'],
            'experience' => ['required', 'string', Rule::enum(ExperienceLevel::class)],
            'work_arrangement' => ['nullable', Rule::enum(WorkArrangement::class)],
            'employment_type' => ['nullable', Rule::enum(EmploymentType::class)],
            'skills_present' => ['sometimes', 'accepted'],
            'skills' => ['nullable', 'array', 'max:20'],
            'skills.*' => ['required', 'integer', 'distinct', 'exists:skills,id'],
            'category' => ['required', 'string', Rule::in(Job::$categories)],
        ];
    }

}
