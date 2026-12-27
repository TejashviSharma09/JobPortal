<?php

namespace App\Http\Controllers\Auth;

use App\Models\User;
use App\Services\Auth\AccountTokens;
use App\Services\Auth\SessionSecurity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class PersonalTokenController
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'abilities' => ['required', 'array', 'min:1', 'max:2'],
            'abilities.*' => ['required', 'string', 'distinct', Rule::in(AccountTokens::ABILITIES)],
            'days' => ['required', 'integer', 'min:1', 'max:30'],
        ]);
        $token = DB::transaction(function () use ($request, $data) {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($user->hasVerifiedEmail() && app(SessionSecurity::class)->matches($request, $user), 403);
            abort_if($user->tokens()->where('expires_at', '>', now())->count() >= 10, 409);
            $created = $user->createToken($data['name'], $data['abilities'], now()->addDays($data['days']));
            $created->accessToken->forceFill(['auth_version' => (int) $user->auth_version])->saveOrFail();

            return $created->plainTextToken;
        });

        return response()->view('security.personal-token', compact('token'))
            ->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function destroy(Request $request, int $token)
    {
        DB::transaction(function () use ($request, $token) {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless(app(SessionSecurity::class)->matches($request, $user), 403);
            abort_unless($user->tokens()->whereKey($token)->delete(), 404);
        });

        return redirect()->route('security.integrations');
    }
}
