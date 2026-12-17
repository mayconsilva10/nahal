<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;

/**
 * `sitemap.xml` (landing page e páginas legais, nas duas línguas) e `robots.txt` para os buscadores.
 * O admin fica de fora dos dois: o caminho dele é secreto.
 */
class SitemapController extends Controller
{
    public function sitemap(): Response
    {
        $pages = [
            ['pt_BR' => route('landing'), 'es' => route('landing.es')],
            ['pt_BR' => route('privacidade', ['idioma' => 'pt_BR']), 'es' => route('privacidade', ['idioma' => 'es'])],
            ['pt_BR' => route('termos', ['idioma' => 'pt_BR']), 'es' => route('termos', ['idioma' => 'es'])],
        ];

        return response()
            ->view('sitemap', ['pages' => $pages])
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    public function robots(): Response
    {
        $lines = [
            'User-agent: *',
            'Allow: /',
            'Sitemap: '.route('sitemap'),
        ];

        return response(implode("\n", $lines)."\n")->header('Content-Type', 'text/plain; charset=UTF-8');
    }

    /**
     * `robots.txt` do domínio do painel (quando separado do site): nada ali deve aparecer nos buscadores.
     */
    public function robotsForApp(): Response
    {
        return response("User-agent: *\nDisallow: /\n")->header('Content-Type', 'text/plain; charset=UTF-8');
    }
}
