<?php

namespace App\Http\Controllers;

use App\Models\Company;
use Illuminate\Http\Request;

class RecruitingCompanyController extends Controller
{
    public function index(Request $request)
    {
        $companies = $request->user()->activeRecruitingCompanies()->orderBy('companies.name')->paginate(30);

        return view('employer.select-company', compact('companies'));
    }
}