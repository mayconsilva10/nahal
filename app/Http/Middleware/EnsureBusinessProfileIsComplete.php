<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Quem entrou pelo Google, Facebook ou Apple e ainda não contou sobre o negócio vai para "Complete seu cadastro".
 */
class EnsureBusinessProfileIsComplete
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->organization?->pending_profile) {
            return redirect()->route('cadastro.completar');
        }

        return $next($request);
    }
}
