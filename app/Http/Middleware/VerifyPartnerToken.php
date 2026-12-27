<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use League\OAuth2\Server\Exception\OAuthServerException;
use League\OAuth2\Server\ResourceServer;
use Symfony\Bridge\PsrHttpMessage\Factory\PsrHttpFactory;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;

final class VerifyPartnerToken
{

    public function handle(Request $request, Closure $next, string $kind, string $scope): Response
    {
        // No Passport cookie authentication and no Sanctum fallback. The
        // Passport resource server verifies the actual JWT signature/time.
        if (!$request->bearerToken()) {
            throw new UnauthorizedHttpException('Bearer');
        }
        try {
            $verified = app(ResourceServer::class)->validateAuthenticatedRequest((new PsrHttpFactory)->createRequest($request));
        } catch (OAuthServerException) {
            throw new UnauthorizedHttpException('Bearer');
        }

        $token = DB::table('oauth_access_tokens')->where('id', $verified->getAttribute('oauth_access_token_id'))
            ->where('client_id', $verified->getAttribute('oauth_client_id'))->where('revoked', false)
            ->where('expires_at', '>', now())->first();
        if (!$token || !DB::table('oauth_clients')->where('id', $token->client_id)->where('revoked', false)->exists()) {
            throw new UnauthorizedHttpException('Bearer');
        }
        $storedScopes = json_decode($token->scopes ?? '[]', true);
        abort_unless(is_array($storedScopes) && in_array($scope, $storedScopes, true)
            && in_array($scope, $verified->getAttribute('oauth_scopes', []), true), 403);

        if ($kind === 'user') {
            abort_unless($token->user_id !== null && (string) $token->user_id === (string) $verified->getAttribute('oauth_user_id'), 403);
            $user = User::query()->find($token->user_id);
            abort_unless($user?->hasVerifiedEmail(), 403);
            $request->attributes->set('partner_user', $user);
        } else {
            abort_unless($token->user_id === null, 403);
        }

        return $next($request);
    }
}
