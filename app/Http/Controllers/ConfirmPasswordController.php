<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class ConfirmPasswordController extends Controller
{
    public function create()
    {
        return response()->view('auth.confirm-password')->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function store(Request $request)
    {
        $request->validate(['password' => ['required', 'string', 'max:1024', 'current_password:web']]);
        $request->session()->passwordConfirmed();

        if ($request->is('spa-auth/*')) return response()->noContent();

        return redirect()->intended(route('security.index'));
    }
}
