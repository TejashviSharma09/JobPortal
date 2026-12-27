<?php

namespace App\Http\Middleware;

use App\Services\Auth\AccountTokens;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class PartnerTokenExchange
{
    public function handle(Request $request, Closure $next): Response
    {
        $grant = $request->input('grant_type');
        $scope = $request->input('scope');
        if (!in_array($grant, ['authorization_code', 'refresh_token', 'client_credentials'], true)) {
            return response()->json(['error' => 'unsupported_grant_type'], 400);
        }
        if (($grant === 'client_credentials' && $scope !== AccountTokens::PARTNER_STATUS)
            || (in_array($grant, ['authorization_code', 'refresh_token'], true) && $scope !== null && $scope !== AccountTokens::PARTNER_JOBS)) {
            return response()->json(['error' => 'invalid_scope'], 400);
        }
        if ($grant === 'authorization_code' && (!is_string($request->input('code_verifier'))
            || !preg_match('/^[A-Za-z0-9._~-]{43,128}$/D', $request->input('code_verifier')))) {
            return response()->json(['error' => 'invalid_request'], 400);
        }

        // League's code/refresh repositories acquire the account lock during
        // validation. Keep it until issuance/rotation has fully committed.
        DB::beginTransaction();
        try {
            $response = $next($request);
            if ($response->isSuccessful()) {
                DB::commit();
            } else {
                DB::rollBack();
            }

            return $response;
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }
}
