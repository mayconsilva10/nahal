<?php

namespace App\Http\Controllers;

use App\Support\Billing\Plan;
use App\Support\Localization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\View\View;

/**
 * Landing page pública: `/` em português e `/es` em espanhol. Quem já entrou vai direto ao Início.
 * O idioma da página fica guardado na sessão para o cadastro e a entrada continuarem nele.
 */
class LandingPageController extends Controller
{
    public function portuguese(Request $request): View|RedirectResponse
    {
        return $this->show($request, 'pt_BR');
    }

    public function spanish(Request $request): View|RedirectResponse
    {
        return $this->show($request, 'es');
    }

    private function show(Request $request, string $locale): View|RedirectResponse
    {
        if ($request->user() !== null) {
            return redirect()->route('inicio');
        }

        App::setLocale($locale);
        $request->session()->put('locale', $locale);

        $prices = [];

        foreach (Localization::countries() as $code => $country) {
            if ($country['locale'] === $locale) {
                $prices[$code] = [
                    'name' => __($country['name']),
                    'price' => Plan::formattedPriceForCountry($code),
                ];
            }
        }

        return view('landing', [
            'locale' => $locale,
            'prices' => $prices,
            'trialDays' => Plan::trialDays(),
            'conversationLimit' => Plan::conversationLimit(),
            'salesWhatsappUrl' => $this->salesWhatsappUrl(),
            'alternates' => [
                'pt_BR' => route('landing'),
                'es' => route('landing.es'),
            ],
        ]);
    }

    /**
     * Link do WhatsApp comercial com uma mensagem pronta no idioma da página (null quando não há número configurado).
     */
    private function salesWhatsappUrl(): ?string
    {
        $number = preg_replace('/\D/', '', (string) config('nahalflow.sales_whatsapp'));

        if ($number === '') {
            return null;
        }

        return 'https://wa.me/'.$number.'?text='.rawurlencode(__('Olá! Quero saber mais sobre o NahalFlow.'));
    }
}
