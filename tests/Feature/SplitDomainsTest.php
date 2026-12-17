<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Servidor com LANDING_DOMAIN e APP_DOMAIN: site (landing, páginas legais, sitemap) num domínio e aplicativo no outro.
 */
class SplitDomainsTest extends TestCase
{
    use RefreshDatabase;

    private const LANDING = 'nahalflow.test';

    private const APP = 'dashboard.nahalflow.test';

    protected function setUp(): void
    {
        parent::setUp();

        config(['nahalflow.domains.landing' => self::LANDING, 'nahalflow.domains.app' => self::APP]);

        $router = $this->app['router'];
        $packageRoutes = collect($router->getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with($route->uri(), 'livewire'));

        $router->setRoutes(new RouteCollection);

        foreach ($packageRoutes as $route) {
            $router->getRoutes()->add($route);
        }

        Route::middleware('web')->group(base_path('routes/web.php'));
        $router->getRoutes()->refreshNameLookups();
        $router->getRoutes()->refreshActionLookups();
    }

    public function test_landing_and_legal_pages_live_on_the_site_domain(): void
    {
        $this->assertSame('https://'.self::LANDING, route('landing'));
        $this->assertSame('https://'.self::LANDING.'/termos', route('termos'));

        $this->get('https://'.self::LANDING.'/')
            ->assertOk()
            ->assertSee('Testar grátis por 14 dias')
            ->assertSee('https://'.self::APP.'/cadastro', false);

        $this->get('https://'.self::LANDING.'/termos')->assertOk();
    }

    public function test_app_routes_live_on_the_dashboard_domain(): void
    {
        $this->assertSame('https://'.self::APP.'/entrar', route('entrar'));
        $this->assertSame('https://'.self::APP.'/stripe/webhook', route('cashier.webhook'));

        $this->get('https://'.self::APP.'/entrar')->assertOk();
        $this->get('https://'.self::APP.'/')->assertRedirect('https://'.self::APP.'/inicio');
        $this->get('https://'.self::APP.'/inicio')->assertRedirect('https://'.self::APP.'/entrar');
    }

    public function test_app_address_opened_on_the_site_domain_goes_to_the_dashboard(): void
    {
        $this->get('https://'.self::LANDING.'/cadastro?cupom=AMIGO20')
            ->assertStatus(301)
            ->assertRedirect('https://'.self::APP.'/cadastro?cupom=AMIGO20');
    }

    public function test_landing_is_not_served_on_the_dashboard_and_dashboard_hides_from_search_engines(): void
    {
        $this->get('https://'.self::APP.'/es')->assertNotFound();

        $this->get('https://'.self::APP.'/robots.txt')
            ->assertOk()
            ->assertSee('Disallow: /');

        $this->get('https://'.self::LANDING.'/robots.txt')
            ->assertOk()
            ->assertSee('Sitemap: https://'.self::LANDING.'/sitemap.xml');
    }

    public function test_signed_in_user_opening_the_site_goes_to_the_dashboard(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('https://'.self::LANDING.'/')
            ->assertRedirect('https://'.self::APP.'/inicio');
    }
}
