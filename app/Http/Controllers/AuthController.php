<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    
public function create()
    {
        return view("auth.create");
    }

    public function store(LoginRequest $request) : RedirectResponse
    {
        // $request->validate([
        //     "email" => "required|email",
        //     "password" => "required",
        // ]);

        $credentials = $request->safe()->only("email", "password");
        $remember = $request->boolean("remember"); 

        if( \Auth::attempt($credentials, $remember) ) {
            $request->session()->regenerate(); 
            return redirect()->intended("/"); 
        } else {
            // return redirect()->back()
            //     ->with("error", __("Invalid credentials"));
            return back()
                ->withErrors(["email" => __("Invalid credentials")])
                ->withInput($request->only("email"));
        }

    }

    public function destroy() : RedirectResponse
    {
        \Auth::logout();
        request()->session()->invalidate();
        request()->session()->regenerateToken();

        return redirect("/"); 
    }
}
