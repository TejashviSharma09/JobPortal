<?php

namespace App\Services\Api;

use App\Models\Job;
use App\Models\SavedJob;
use App\Models\User;
use App\Services\Auth\SessionSecurity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SaveJobIdempotently
{
    public function execute(Request $request, int $jobId): JsonResponse
    {
        $key = $request->header('Idempotency-Key');
        if (!is_string($key) || !preg_match('/^[A-Za-z0-9._~-]{16,128}$/D', $key)) {
            throw ValidationException::withMessages(['Idempotency-Key' => 'Provide a unique 16–128 character idempotency key.']);
        }

        return DB::transaction(function () use ($request, $jobId, $key) {
            // Lock the account before checking the ledger and writing the bookmark.
            // This also serializes with password/MFA/session revocation.
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($user->hasVerifiedEmail() && app(SessionSecurity::class)->matches($request, $user), 403);

            // Re-authorize the resource even on replay: a private job must not leak.
            Job::query()->publiclyVisible()->whereKey($jobId)->lockForUpdate()->firstOrFail();
            $scope = ['user_id' => $user->id, 'operation' => 'v1.saved-jobs.store', 'key_hash' => hash('sha256', $key)];
            $fingerprint = hash('sha256', (string) $jobId);
            $ledger = DB::table('api_idempotency_keys')->where($scope);
            $entry = $ledger->where('expires_at', '>', now())->first();
            if ($entry) {
                abort_unless(hash_equals($entry->request_hash, $fingerprint), 409);

                return response()->json(json_decode($entry->response_body, true, 512, JSON_THROW_ON_ERROR), $entry->response_status)
                    ->header('Idempotency-Replayed', 'true');
            }

            DB::table('api_idempotency_keys')->where($scope)->delete();
            SavedJob::upsert([['user_id' => $user->id, 'job_id' => $jobId]], ['user_id', 'job_id'], ['updated_at']);
            $body = ['data' => ['job_id' => $jobId, 'saved' => true]];
            DB::table('api_idempotency_keys')->insert($scope + [
                'request_hash' => $fingerprint, 'response_status' => 200,
                'response_body' => json_encode($body, JSON_THROW_ON_ERROR), 'expires_at' => now()->addDay(),
            ]);

            return response()->json($body)->header('Idempotency-Replayed', 'false');
        }, 3);
    }
}
