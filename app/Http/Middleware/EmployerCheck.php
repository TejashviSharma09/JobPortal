<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// No longer user due to architectural changes from employer to company
 
class EmployerCheck
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if( null === $request->user() || null === $request->user()->employer ) {
            return redirect()->route("employer.create")
                ->with("error", __("You need to register as an employer first!"));
        }

        return $next($request);
    }
}
