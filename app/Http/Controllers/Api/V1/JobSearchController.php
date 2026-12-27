<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\Api\V1\JobResource;
use App\Services\Search\PublicJobSearch;
use Illuminate\Http\Request;

final class JobSearchController
{
    public function __invoke(Request $request, PublicJobSearch $search)
    {
        $data = $request->validate(['q' => ['required', 'string', 'min:2', 'max:200'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:10'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:20']]);
        $page = (int) ($data['page'] ?? 1);
        $perPage = (int) ($data['per_page'] ?? 20);
        $result = $search->results($data['q']);
        $rows = $result['rows'];

        return response()->json([
            'data' => JobResource::collection($rows->forPage($page, $perPage)->values())->resolve($request),
            'meta' => ['page' => $page, 'per_page' => $perPage, 'has_more' => $page < 10 && $rows->count() > $page * $perPage,
                'backend' => $result['backend']],
        ])->header('Cache-Control', 'no-store');
    }
}
