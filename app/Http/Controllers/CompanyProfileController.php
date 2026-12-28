<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateCompanyRequest;
use App\Models\Company;
use App\Models\User;
use App\Services\AuditTrail;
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
            $company->fill($request->safe()->only(['name', 'website', 'description']));
            $invalidated = $company->isDirty(['name', 'website']) && $company->verified_at !== null;
            if ($company->isDirty(['name', 'website'])) {
                $company->forceFill(['verified_at' => null, 'verified_by' => null, 'google_place_id' => null,
                    'verification_revision' => $company->verification_revision + 1]);
            }
            if (!$company->saveOrFail()) {
                throw new \RuntimeException('Company profile could not be saved.');
            }
            if ($company->wasChanged(['name', 'website', 'description'])) {
                AuditTrail::record($actor, $company->id, 'company.profile_updated', 'company', $company->id);
            }
            if ($invalidated) {
                AuditTrail::record($actor, $company->id, 'company.verification_invalidated', 'company', $company->id);
            }
        });

        if ($request->is('api/v1/spa/*')) return response()->noContent();

        return redirect()->route('company-profile.edit', $company)->with('success', __('Company profile updated.'));
    }
}