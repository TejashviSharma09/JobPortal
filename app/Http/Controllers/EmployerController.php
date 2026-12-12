<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreEmployerRequest;
use App\Models\Employer;
use Illuminate\Http\Request;

class EmployerController extends Controller
{
    
    // create the controller constructor to enforce the policy 
    public function __construct() {
        $this->authorizeResource(Employer::class, "employer"); 
    }

    public function create()
    {
        return view("employer.create"); 
    }

    public function store(StoreEmployerRequest $request)
    {
        // auth()->user()->employer()->create(
        //     $request->validate([
        //         "company_name" => "required|min:3|unique:employers,company_name",
        //     ])
        // );

        $request->user()->employer()->create(
            $request->validated()
        );

        return redirect()->route("jobs.index")
            ->with("succcess", "Your employer account was created."); 
    }

    
}
