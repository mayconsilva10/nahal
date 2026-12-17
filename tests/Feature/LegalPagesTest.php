<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Support\Demo\BusinessRepository;
use App\Support\Localization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class LegalPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_privacy_policy_opens_in_portuguese_for_visitors(): void
    {
        $this->withHeader('Accept-Language', 'pt-BR')
            ->get(route('privacidade'))
            ->assertOk()
            ->assertSee('<html lang="pt-BR">', false)
            ->assertSee('Política de privacidade')
            ->assertSee('Última atualização:')
            ->assertSee('LGPD')
            ->assertSee('Meta (WhatsApp Business)')
            ->assertSee('Google (Gemini)')
            ->assertSee('Stripe')
            ->assertSee('Cookies')
            ->assertSee('Versão '.config('serviceflow.legal.version'));
    }

    public function test_privacy_policy_in_spanish_has_a_section_for_each_country(): void
    {
        $this->withHeader('Accept-Language', 'es-MX')
            ->get(route('privacidade'))
            ->assertOk()
            ->assertSee('<html lang="es">', false)
            ->assertSee('Política de privacidad')
            ->assertSee('Última actualización:')
            ->assertSeeInOrder(['España (Reglamento General', 'Representante en la Unión Europea', 'Bases legales', 'Transferencias internacionales', 'Agencia Española de Protección de Datos'])
            ->assertSee('México (Ley Federal de Protección de Datos Personales en Posesión de los Particulares)')
            ->assertSee('Colombia (Ley 1581 de 2012')
            ->assertDontSee('Última atualização:');
    }

    public function test_terms_of_use_open_in_both_languages(): void
    {
        $this->get(route('termos', ['idioma' => 'pt_BR']))
            ->assertOk()
            ->assertSee('Termos de uso')
            ->assertSee('14 dias grátis')
            ->assertSee('Cupons de desconto')
            ->assertSee('300 conversas por mês')
            ->assertSee('Uso aceitável do WhatsApp')
            ->assertSee('Cancelamento');

        $this->get(route('termos', ['idioma' => 'es']))
            ->assertOk()
            ->assertSee('Términos de uso')
            ->assertSee('14 días gratis')
            ->assertSee('Cupones de descuento')
            ->assertSee('300 conversaciones al mes')
            ->assertSee('Uso aceptable de WhatsApp')
            ->assertSee('Cancelación');
    }

    public function test_language_choice_in_the_query_overrides_the_browser_and_unknown_languages_are_ignored(): void
    {
        $this->withHeader('Accept-Language', 'pt-BR')
            ->get(route('privacidade', ['idioma' => 'es']))
            ->assertOk()
            ->assertSee('Política de privacidad');

        $this->withHeader('Accept-Language', 'pt-BR')
            ->get(route('privacidade', ['idioma' => 'xx']))
            ->assertOk()
            ->assertSee('Última atualização:');
    }

    public function test_page_links_to_the_other_language(): void
    {
        $response = $this->get(route('termos', ['idioma' => 'pt_BR']))->assertOk();

        foreach (array_keys(Localization::locales()) as $locale) {
            $response->assertSee(route('termos', ['idioma' => $locale]), false);
        }
    }

    public function test_logged_in_user_sees_the_pages_in_their_language(): void
    {
        $user = User::factory()->create(['locale' => 'es']);

        $this->actingAs($user)
            ->get(route('termos'))
            ->assertOk()
            ->assertSee('Términos de uso');
    }

    public function test_entry_screens_link_to_the_legal_pages_in_the_footer(): void
    {
        foreach (['boas-vindas', 'entrar', 'cadastro'] as $routeName) {
            $this->get(route($routeName))
                ->assertOk()
                ->assertSee(route('termos'), false)
                ->assertSee(route('privacidade'), false);
        }
    }

    public function test_unfilled_company_fields_are_marked_to_be_completed(): void
    {
        $this->get(route('privacidade', ['idioma' => 'pt_BR']))->assertSee('[PREENCHER: razão social]');
        $this->get(route('termos', ['idioma' => 'es']))->assertSee('[PREENCHER: razón social]');
    }

    public function test_last_registration_step_links_to_terms_and_privacy_in_a_new_tab(): void
    {
        Livewire::test('pages::auth.register')
            ->set('step', 4)
            ->assertSee('Ao criar a conta, você concorda com os')
            ->assertSee('href="'.route('termos').'" target="_blank"', false)
            ->assertSee('href="'.route('privacidade').'" target="_blank"', false)
            ->assertSee('Termos de uso')
            ->assertSee('Política de privacidade');
    }

    public function test_registration_links_are_translated_to_spanish(): void
    {
        app()->setLocale('es');

        Livewire::test('pages::auth.register')
            ->set('step', 4)
            ->assertSee('Al crear la cuenta, aceptas los')
            ->assertSee('Términos de uso')
            ->assertSee('Política de privacidad')
            ->assertDontSee(':terms');
    }

    public function test_creating_an_account_records_the_terms_acceptance_with_date_and_version(): void
    {
        Carbon::setTestNow('2026-12-16 10:30:00');
        config(['serviceflow.legal.version' => '2026-12-16']);

        Livewire::test('pages::auth.register')
            ->set('name', 'Ana Paula Costa')
            ->set('phone', '(11) 98765-4321')
            ->set('email', 'ana@exemplo.com.br')
            ->set('password', 'senha-forte-1')
            ->set('password_confirmation', 'senha-forte-1')
            ->set('businessName', 'Ana Elétrica')
            ->set('activity', 'Eletricista')
            ->set('country', 'BR')
            ->set('city', 'São Paulo - SP')
            ->set('step', 4)
            ->call('nextStep')
            ->assertSet('step', 5);

        $user = User::where('email', 'ana@exemplo.com.br')->firstOrFail();
        $this->assertSame('2026-12-16 10:30:00', $user->terms_accepted_at->toDateTimeString());
        $this->assertSame('2026-12-16', $user->terms_version);
    }

    public function test_complete_profile_links_to_the_legal_pages(): void
    {
        $user = $this->userWithPendingProfile();

        $this->actingAs($user)
            ->get(route('cadastro.completar'))
            ->assertOk()
            ->assertSee('Ao concluir, você concorda com os')
            ->assertSee('href="'.route('termos').'" target="_blank"', false)
            ->assertSee('href="'.route('privacidade').'" target="_blank"', false);
    }

    public function test_completing_the_profile_records_the_terms_acceptance(): void
    {
        Carbon::setTestNow('2026-12-16 11:00:00');
        config(['serviceflow.legal.version' => 'v2']);
        $user = $this->userWithPendingProfile();
        $this->assertNull($user->terms_accepted_at);

        $this->actingAs($user);

        Livewire::test('pages::auth.complete-profile')
            ->set('businessName', 'Ana Elétrica')
            ->set('activity', BusinessRepository::ACTIVITIES[0])
            ->set('country', 'BR')
            ->set('city', 'Campinas - SP')
            ->set('phone', '(19) 99876-5432')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('finished', true);

        $user->refresh();
        $this->assertSame('2026-12-16 11:00:00', $user->terms_accepted_at->toDateTimeString());
        $this->assertSame('v2', $user->terms_version);
    }

    private function userWithPendingProfile(): User
    {
        $organization = Organization::factory()->create(['pending_profile' => true]);

        return User::factory()->for($organization)->create(['name' => 'Ana Souza']);
    }
}
