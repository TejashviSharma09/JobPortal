<?php

namespace App\Http\Controllers;

use App\Actions\ManageCompanyMembership;
use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Http\Requests\StoreCompanyMemberRequest;
use App\Http\Requests\UpdateCompanyMemberRequest;
use App\Models\Company;
use Illuminate\Http\Request;

class CompanyMembershipController extends Controller
{
    public function index(Request $request, Company $company)
    {
        $this->authorize('manageRecruiters', $company);
        $isOwner = $request->user()->can('manageOwnership', $company);
        $roles = $isOwner ? ['admin', 'recruiter', 'viewer'] : ['recruiter', 'viewer'];
        $members = $company->memberships()->with('user:id,name,email')->orderBy('id')->paginate(20);

        return view('company.members', compact('company', 'members', 'roles'));
    }

    public function store(StoreCompanyMemberRequest $request, Company $company, ManageCompanyMembership $action)
    {
        $action->provision($request->user(), $company, $request->validated('email'), MembershipRole::from($request->validated('role')));

        if ($request->is('api/v1/spa/*')) return response()->noContent();

        return redirect()->route('company-members.index', $company)->with('success', __('Membership provisioned.'));
    }

    public function update(UpdateCompanyMemberRequest $request, Company $company, string $member, ManageCompanyMembership $action)
    {
        $memberId = filter_var($member, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
        abort_unless($memberId !== false, 404);
        $action->update($request->user(), $company, $memberId,
            MembershipRole::from($request->validated('role')), MembershipStatus::from($request->validated('status')));

        if ($request->is('api/v1/spa/*')) return response()->noContent();

        return redirect()->route('company-members.index', $company)->with('success', __('Membership updated.'));
    }
}