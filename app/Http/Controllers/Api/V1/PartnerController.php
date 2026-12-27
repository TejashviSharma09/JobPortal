<?php

namespace App\Http\Controllers\Api\V1;

use App\Services\CompanyRecruitmentQueries;
use Illuminate\Http\Request;

final class PartnerController
{
    public function jobs(Request $request, string $company, CompanyRecruitmentQueries $queries)
    {
        $actor = $request->attributes->get('partner_user');
        $tenant = $queries->selectCompany($actor, $company);
        $jobs = $tenant->jobs()->tenantResolved()->orderByDesc('job_listings.id')
            ->paginate(15, ['job_listings.id', 'job_listings.title', 'job_listings.status']);

        return response()->json([
            'data' => $jobs->getCollection()->map(fn ($job) => [
                'id' => $job->id, 'title' => $job->title, 'status' => $job->status->value,
            ])->values(),
            'meta' => ['current_page' => $jobs->currentPage(), 'last_page' => $jobs->lastPage(), 'total' => $jobs->total()],
        ])->header('Cache-Control', 'no-store');
    }

    public function status()
    {
        return response()->json(['data' => ['integration' => 'recruitment-partner', 'status' => 'available']]);
    }
}
