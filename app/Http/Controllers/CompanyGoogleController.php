<?php
namespace App\Http\Controllers;

use App\Models\Company;
use App\Services\Integrations\CompanyGoogleReviews;
use App\Services\AuditTrail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class CompanyGoogleController extends Controller
{
    public function update(Request $request, Company $company)
    {
        // Operator must independently verify the business listing. A company
        // owner cannot choose an unrelated high-rated Google place.
        $data = $request->validate(['place_id' => ['nullable','string','max:255','regex:/^[A-Za-z0-9_-]+$/D']]);
        DB::transaction(function () use ($request, $company, $data) {
            $current = Company::lockForUpdate()->findOrFail($company->id);
            abort_unless($current->verified_at || empty($data['place_id']), 422);
            $current->forceFill(['google_place_id' => $data['place_id'] ?? null])->saveOrFail();
            AuditTrail::record($request->user(), $current->id, 'company.google_place_updated', 'company', $current->id);
        });
        return to_route('platform-admin.companies')->with('success', __('Google listing updated.'));
    }

    public function reviews(Company $company, CompanyGoogleReviews $service)
    {
        abort_unless(config('google_maps.reviews_enabled') && filled(config('google_maps.places_key'))
            && $company->verified_at && $company->google_place_id && $company->jobs()->publiclyVisible()->exists(), 404);
        $reviews = $service->fetch($company);
        return response()->view('company.google-reviews', compact('reviews'), $reviews === null ? 503 : 200)
            ->header('Cache-Control', 'private, no-store');
    }
}
