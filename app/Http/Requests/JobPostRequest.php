<?php

namespace App\Http\Requests;

use App\Enums\ExperienceLevel;
use App\Models\Job;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Auth\Access\Response;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Gate;

class JobPostRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    // public function authorize(): bool
    public function authorize(): Response
    {
        // return true;
        return $this->isMethod("POST")
            ? Gate::inspect("create", Job::class)
            : Gate::inspect("update", $this->route("employer_job_post"));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        // return [
        //     "title" => "required|string|max:255", 
        //     "location" => "required|string|max:255", 
        //     "salary" => "required|numeric|min:5000", 
        //     "description" => "required|string", 
        //     "experience" => "required|in:" . implode(",", array_column(ExperienceLevel::cases(), "value")),
        //     "category" => "required|in:" . implode(",", Job::$categories), 
        // ];

        return [
            'title' => ['required', 'string', 'max:255'],
            'location' => ['required', 'string', 'max:255'],
            'salary' => [
                'required', 'integer',
                'min:5000', 'max:4294967295',
            ],
            'description' => [
                'required', 'string', 'max:10000',
            ],
            'experience' => [
                'required', 'string',
                Rule::enum(ExperienceLevel::class),
            ],
            'category' => [
                'required', 'string',
                Rule::in(Job::$categories),
            ],
        ];
    }
}
