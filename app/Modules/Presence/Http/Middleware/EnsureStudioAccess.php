<?php

namespace App\Modules\Presence\Http\Middleware;

use App\Modules\Presence\Services\StudioAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureStudioAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user() !== null && StudioAccess::allows($request->user()), 403);

        return $next($request);
    }
}
