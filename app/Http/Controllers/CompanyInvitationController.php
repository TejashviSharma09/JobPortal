<?php

namespace App\Http\Controllers;

use App\Actions\ManageCompanyInvitations;
use App\Enums\MembershipRole;
use App\Http\Requests\StoreCompanyInvitationRequest;
use App\Models\Company;
use App\Models\CompanyInvitation;
use Illuminate\Http\Request;

class CompanyInvitationController extends Controller
{
    public function index(Request $request, Company $company)
    {
        $this->authorize('manageRecruiters', $company);
        $roles = $request->user()->can('manageOwnership', $company)
            ? ['admin', 'recruiter', 'viewer'] : ['recruiter', 'viewer'];
        $invitations = $company->invitations()->latest('id')->paginate(20);

        return response()->view('company.invitations', compact('company', 'roles', 'invitations'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(StoreCompanyInvitationRequest $request, Company $company, ManageCompanyInvitations $action)
    {
        $action->invite($request->user(), $company, $request->validated('email'), MembershipRole::from($request->validated('role')));

        if ($request->is('api/v1/spa/*')) return response()->noContent();

        return to_route('company-invitations.index', $company)->with('success', __('Invitation created. Email delivery is queued.'));
    }

    public function destroy(Request $request, Company $company, string $invitation, ManageCompanyInvitations $action)
    {
        $action->revoke($request->user(), $company, $invitation);

        if ($request->is('api/v1/spa/*')) return response()->noContent();

        return to_route('company-invitations.index', $company)->with('success', __('Invitation revoked.'));
    }

    public function inbox(Request $request)
    {
        $invitations = CompanyInvitation::pending()
            ->where('email_key', CompanyInvitation::emailKey($request->user()->email))
            ->with('company:id,name')->latest('id')->paginate(20);

        return response()->view('company.invitation-inbox', compact('invitations'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function accept(Request $request, CompanyInvitation $invitation, ManageCompanyInvitations $action)
    {
        $action->accept($request->user(), $invitation);

        if ($request->is('api/v1/spa/*')) return response()->noContent();

        return to_route('my-company-invitations.index')->with('success', __('Invitation accepted. Your membership is active.'));
    }
}
