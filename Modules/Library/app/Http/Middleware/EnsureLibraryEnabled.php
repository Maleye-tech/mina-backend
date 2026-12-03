<?php

namespace Modules\Library\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureLibraryEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless((bool) config('library.enabled', true), 404);

        return $next($request);
    }
}
