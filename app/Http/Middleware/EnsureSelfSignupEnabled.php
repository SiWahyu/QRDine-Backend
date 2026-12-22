<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureSelfSignupEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless((bool) config('tenancy.self_signup', false), 404);

        return $next($request);
    }
}
