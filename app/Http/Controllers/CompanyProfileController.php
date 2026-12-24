<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateCompanyRequest;
use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class CompanyProfileController extends Controller
{
    public function edit(Company $company)
    {
        $this->authorize('update', $company);

        return view('company.edit', compact('company'));
    }

    public function update(UpdateCompanyRequest $request, Company $company)
    {
        DB::transaction(function () use ($request, $company) {
            $company = Company::query()->lockForUpdate()->findOrFail($company->id);
            $actor = User::findOrFail($request->user()->id);
            Gate::forUser($actor)->authorize('update', $company);
            if (!$company->fill($request->safe()->only(['name', 'website', 'description']))->saveOrFail()) {
                throw new \RuntimeException('Company profile could not be saved.');
            }
        });

        return redirect()->route('company-profile.edit', $company)->with('success', 'Company profile updated.');
    }
}