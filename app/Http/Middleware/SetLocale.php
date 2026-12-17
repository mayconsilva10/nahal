<?php

namespace App\Http\Middleware;

use App\Support\Localization;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mostra as telas no idioma de quem entrou (`users.locale`); visitante vê no idioma escolhido na landing page
 * (guardado na sessão) ou no idioma do navegador, com português quando o navegador pede um idioma que o sistema
 * não atende.
 */
class SetLocale
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $userLocale = $request->user()?->locale;
        $chosenLocale = $request->hasSession() ? $request->session()->get('locale') : null;

        App::setLocale(match (true) {
            Localization::isSupportedLocale($userLocale) => $userLocale,
            is_string($chosenLocale) && Localization::isSupportedLocale($chosenLocale) => $chosenLocale,
            default => Localization::fromBrowser($request),
        });

        return $next($request);
    }
}
