<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreEmployerRequest;
use App\Models\Employer;
use Illuminate\Http\Request;
use Illuminate\Database\UniqueConstraintViolationException;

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

        // $request->user()->employer()->create(
        //     $request->validated()
        // );
        try {
            $request->user()->employer()->create($request->validated());
        } catch (UniqueConstraintViolationException $exception) {
            if ($request->user()->employer()->exists()) {
                return redirect()->route('jobs.index')
                    ->with('error', 'Your employer account already exists.');
            }

            throw $exception;
        }

        return redirect()->route("jobs.index")
            ->with("succcess", "Your employer account was created."); 
    }

    
}
