<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class NavigationTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function internalAreas(): array
    {
        return [
            'mais' => ['mais', 'Mais'],
        ];
    }

    /**
     * @return array<string, array{string, string, bool}>
     */
    public static function guestAreas(): array
    {
        return [
            'boas-vindas' => ['boas-vindas', 'Boas-vindas', false],
            'entrar' => ['entrar', 'Entrar', false],
            'cadastro' => ['cadastro', 'Criar conta', false],
            'recuperar senha' => ['senha.recuperar', 'Recuperar senha', false],
            'entrevista' => ['entrevista', 'Vamos conhecer seu negócio', true],
        ];
    }

    public function test_root_shows_landing_page_to_visitor(): void
    {
        $this->get('/')->assertOk()->assertViewIs('landing');
    }

    public function test_root_redirects_signed_in_user_to_home(): void
    {
        $this->signIn();

        $this->get('/')
            ->assertRedirect(route('inicio'));
    }

    #[DataProvider('internalAreas')]
    public function test_internal_area_renders_with_navigation(string $routeName, string $title): void
    {
        $this->signIn();

        $response = $this->get(route($routeName));

        $response->assertOk()
            ->assertSee('<title>'.$title.' · ServiceFlow</title>', false)
            ->assertDontSee('em construção')
            ->assertSee('Navegação principal')
            ->assertSee(route('mensagens.index'), false)
            ->assertSee(route('ordens-de-servico.index'), false)
            ->assertSee('Maycon Oliveira');
    }

    public function test_current_area_is_marked_as_active(): void
    {
        $this->signIn();

        $response = $this->get(route('agenda.index'));

        $response->assertOk();
        $this->assertSame(2, substr_count($response->getContent(), 'aria-current="page"'), 'Sidebar e barra inferior devem marcar a área atual.');
        $this->assertMatchesRegularExpression('/href="'.preg_quote(route('agenda.index'), '/').'"\s+aria-current="page"/', $response->getContent());
    }

    public function test_desktop_sidebar_can_be_collapsed(): void
    {
        $this->signIn();

        $this->get(route('inicio'))
            ->assertOk()
            ->assertSee('data-sidebar-toggle', false)
            ->assertSee('Recolher menu')
            ->assertSee("localStorage.getItem('sf-sidebar')", false);
    }

    public function test_messages_page_uses_full_screen_layout(): void
    {
        $this->signIn();

        $this->get(route('mensagens.index'))
            ->assertOk()
            ->assertSee('lg:flex lg:h-dvh lg:flex-col', false)
            ->assertSee('lg:min-h-0 lg:flex-1 lg:p-0', false)
            ->assertDontSee('max-w-5xl', false);

        $this->get(route('inicio'))
            ->assertOk()
            ->assertSee('max-w-5xl', false);
    }

    public function test_mobile_navigation_has_five_areas(): void
    {
        $this->signIn();

        $content = $this->get(route('inicio'))->getContent();

        foreach (['Início', 'Mensagens', 'Serviços', 'Agenda', 'Mais'] as $label) {
            $this->assertStringContainsString($label, $content);
        }

        $this->assertSame(5, preg_match_all('/<li>\s*<a[^>]*min-h-16/s', $content));
    }

    public function test_unread_messages_count_is_derived_from_demo_data(): void
    {
        $this->signIn();

        $this->get(route('inicio'))->assertSee('4<span class="sr-only"> não lidas</span>', false);
    }

    #[DataProvider('guestAreas')]
    public function test_guest_area_renders_without_main_navigation(string $routeName, string $title, bool $signedIn): void
    {
        if ($signedIn) {
            $this->signIn();
        }

        $this->get(route($routeName))
            ->assertOk()
            ->assertSee($title)
            ->assertSee('ServiceFlow')
            ->assertDontSee('Navegação principal');
    }

    public function test_pages_use_brazilian_portuguese(): void
    {
        $this->signIn();

        $this->get(route('inicio'))->assertSee('<html lang="pt-BR">', false);
        $this->assertSame('pt_BR', app()->getLocale());
        $this->assertSame('America/Sao_Paulo', config('app.timezone'));
    }
}
