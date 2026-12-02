<?php

namespace App\Http\Middleware;

use App\Support\BomsCache;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class BumpReadCacheOnMutation
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $request->isMethodSafe()
            && $response->getStatusCode() < 400
            && ! $request->routeIs('login', 'login.process', 'logout')
        ) {
            BomsCache::bumpAll();
        }

        return $response;
    }
}
