<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Área administrativa: em português, fora dos buscadores e invisível para quem não é admin.
 *
 * - Todas as respostas levam `X-Robots-Tag: noindex, nofollow`.
 * - Parâmetro "guest" (tela de entrada): visitante entra; admin já logado vai ao painel; outro usuário recebe 404.
 * - Sem parâmetro: só admin; visitante e não-admin recebem 404, como se a página não existisse.
 */
class EnsureUserIsAdmin
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, ?string $mode = null): Response
    {
        app()->setLocale('pt_BR');

        $user = Auth::user();

        if ($mode === 'guest') {
            if ($user?->isAdmin()) {
                return redirect()->route('admin.inicio');
            }

            abort_if($user !== null, 404);
        } else {
            abort_unless($user?->isAdmin(), 404);
        }

        $response = $next($request);
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
