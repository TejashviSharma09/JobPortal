<?php

namespace App\Http\Controllers;

use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Http\Requests\StoreEmployerRequest;
// use App\Models\Employer;
// use Illuminate\Http\Request;
// use Illuminate\Database\UniqueConstraintViolationException;
use App\Models\Company;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;


class EmployerController extends Controller
{
    
    // create the controller constructor to enforce the policy 
    public function __construct() {
        // $this->authorizeResource(Employer::class, "employer"); 
    }

    public function create()
    {
        $this->authorize('create', Company::class);

        return view('employer.create');
    }

    public function store(StoreEmployerRequest $request)
    {
        $this->authorize('create', Company::class);

        // An independent new company, never join an existing one by name.
        $company = DB::transaction(function () use ($request) {
            $company = Company::create([
                'name' => $request->validated('company_name'),
                'slug' => 'company-'.Str::uuid(),
            ]);
            $company->users()->attach($request->user()->id, [
                'role' => MembershipRole::Owner->value,
                'status' => MembershipStatus::Active->value,
            ]);

            return $company;
        });

        return redirect()->route('employer-job-post.index', ['company_id' => $company->id])
            ->with('success', __('Your company was created.'));
    }

    
}
