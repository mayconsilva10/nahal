<?php

namespace Tests\Feature;

use App\Support\Billing\CouponCode;
use App\Support\Billing\Plan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LandingPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_portuguese_landing_page_opens_with_meta_and_brazilian_price(): void
    {
        $this->withHeader('Accept-Language', 'es-MX')
            ->get(route('landing'))
            ->assertOk()
            ->assertSee('<html lang="pt-BR">', false)
            ->assertSee('<title>Assistente de WhatsApp para prestadores de serviço · ServiceFlow</title>', false)
            ->assertSee('<meta name="description" content="O assistente responde seus clientes no WhatsApp', false)
            ->assertSee('<link rel="canonical" href="'.route('landing').'">', false)
            ->assertSee('<link rel="alternate" hreflang="pt-BR" href="'.route('landing').'">', false)
            ->assertSee('<link rel="alternate" hreflang="es" href="'.route('landing.es').'">', false)
            ->assertSee('<link rel="alternate" hreflang="x-default" href="'.route('landing').'">', false)
            ->assertSee('<meta property="og:title" content="Assistente de WhatsApp para prestadores de serviço">', false)
            ->assertSee('<meta property="og:locale" content="pt_BR">', false)
            ->assertSee('Seu WhatsApp atendendo clientes sozinho.')
            ->assertSee('Testar grátis por 14 dias')
            ->assertSee('Como funciona')
            ->assertSee(Plan::formattedPriceForCountry('BR'))
            ->assertDontSee('data-price="MX"', false)
            ->assertSee(route('cadastro'), false)
            ->assertSee(route('termos', ['idioma' => 'pt_BR']), false)
            ->assertSee(route('privacidade', ['idioma' => 'pt_BR']), false);
    }

    public function test_spanish_landing_page_opens_with_meta_and_a_price_per_country(): void
    {
        $this->withHeader('Accept-Language', 'pt-BR')
            ->get(route('landing.es'))
            ->assertOk()
            ->assertSee('<html lang="es">', false)
            ->assertSee('<title>Asistente de WhatsApp para prestadores de servicios · ServiceFlow</title>', false)
            ->assertSee('<link rel="canonical" href="'.route('landing.es').'">', false)
            ->assertSee('<link rel="alternate" hreflang="pt-BR" href="'.route('landing').'">', false)
            ->assertSee('<meta property="og:locale" content="es_ES">', false)
            ->assertSee('Tu WhatsApp atendiendo clientes solo.')
            ->assertSee('Probar gratis por 14 días')
            ->assertSee('¿Dónde trabajas?')
            ->assertSee('Colombia')
            ->assertSee('España')
            ->assertSee('data-price="MX"', false)
            ->assertSee('data-price="ES"', false)
            ->assertSee(Plan::formattedPriceForCountry('MX'))
            ->assertSee(Plan::formattedPriceForCountry('ES'))
            ->assertDontSee(Plan::formattedPriceForCountry('BR'))
            ->assertSee(route('termos', ['idioma' => 'es']), false);
    }

    public function test_animated_conversation_and_steps_use_the_page_language(): void
    {
        $this->get(route('landing'))
            ->assertOk()
            ->assertSee('x-data="landingChat(5)"', false)
            ->assertSee('x-data="landingSteps(3)"', false)
            ->assertSee('x-data="landingReveal"', false)
            ->assertSeeInOrder(['Oi! Vocês limpam ar-condicionado?', 'Combinado! Sábado às 9h está marcado.', 'Serviço marcado na agenda']);

        $this->get(route('landing.es'))
            ->assertOk()
            ->assertSee('x-data="landingChat(5)"', false)
            ->assertSeeInOrder(['¡Hola! ¿Limpian aires acondicionados?', '¡Listo! Quedó agendado el sábado a las 9.', 'Servicio agendado'])
            ->assertDontSee('Oi! Vocês limpam ar-condicionado?');
    }

    public function test_prices_follow_the_subscription_currency_of_each_country(): void
    {
        $this->assertStringContainsString('69', Plan::formattedPriceForCountry('BR'));
        $this->assertStringContainsString('R$', Plan::formattedPriceForCountry('BR'));
        $this->assertStringContainsString('14', Plan::formattedPriceForCountry('MX'));
        $this->assertStringContainsString('€', Plan::formattedPriceForCountry('ES'));
    }

    public function test_language_chosen_on_the_landing_page_carries_over_to_sign_up(): void
    {
        $this->withHeader('Accept-Language', 'pt-BR')->get(route('landing.es'))->assertOk();

        $this->withHeader('Accept-Language', 'pt-BR')
            ->get(route('boas-vindas'))
            ->assertSee('Empezar ahora');
    }

    public function test_signed_in_user_goes_to_home_from_both_versions(): void
    {
        $this->signIn();

        $this->get(route('landing'))->assertRedirect(route('inicio'));
        $this->get(route('landing.es'))->assertRedirect(route('inicio'));
    }

    public function test_coupon_link_on_landing_page_is_still_remembered(): void
    {
        $this->get(route('landing', ['cupom' => 'AMIGO20']))
            ->assertOk()
            ->assertSessionHas(CouponCode::SESSION_KEY, 'AMIGO20');
    }

    public function test_sitemap_lists_both_languages_without_admin(): void
    {
        config(['admin.path' => 'painel-secreto']);

        $response = $this->get(route('sitemap'))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
            ->assertSee('<loc>'.route('landing').'</loc>', false)
            ->assertSee('<loc>'.route('landing.es').'</loc>', false)
            ->assertSee('hreflang="es"', false)
            ->assertSee('hreflang="x-default"', false);

        $this->assertStringNotContainsString('painel-secreto', $response->getContent());
        $this->assertStringNotContainsString('/inicio', $response->getContent());
    }

    public function test_robots_txt_points_to_sitemap(): void
    {
        $this->get(route('robots'))
            ->assertOk()
            ->assertSee('User-agent: *')
            ->assertSee('Sitemap: '.route('sitemap'));
    }
}
