<?php

namespace App\Http\Controllers;

use App\Support\Localization;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;
use Illuminate\View\View;

/**
 * Política de Privacidade e Termos de Uso: páginas públicas, no idioma da tela ou no escolhido em `?idioma=`.
 * O texto de cada idioma fica num Blade próprio em resources/views/legal/{documento}/{idioma}.blade.php.
 */
class LegalPageController extends Controller
{
    public function privacy(Request $request): View
    {
        return $this->show($request, 'privacy', 'Política de privacidade');
    }

    public function terms(Request $request): View
    {
        return $this->show($request, 'terms', 'Termos de uso');
    }

    private function show(Request $request, string $document, string $title): View
    {
        $requestedLocale = $request->query('idioma');

        if (is_string($requestedLocale) && Localization::isSupportedLocale($requestedLocale)) {
            App::setLocale($requestedLocale);
        }

        $locale = App::getLocale();

        return view('legal.page', [
            'document' => $document,
            'title' => $title,
            'locale' => $locale,
            'content' => "legal.{$document}.{$locale}",
            'updatedAt' => Carbon::parse(config('serviceflow.legal.updated_at'))->locale($locale)->isoFormat('LL'),
            'version' => config('serviceflow.legal.version'),
        ]);
    }
}
