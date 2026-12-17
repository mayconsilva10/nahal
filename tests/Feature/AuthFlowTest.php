<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Support\Demo\BusinessRepository;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Livewire\Livewire;
use Tests\TestCase;

class AuthFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_welcome_offers_both_ways_in(): void
    {
        $this->get(route('boas-vindas'))
            ->assertOk()
            ->assertSee('Seu trabalho organizado. Sem complicação.')
            ->assertSee('Começar agora')
            ->assertSee('Já tenho uma conta')
            ->assertSee('href="'.route('cadastro').'"', false)
            ->assertSee('href="'.route('entrar').'"', false)
            ->assertDontSee('Navegação principal');
    }

    public function test_root_shows_landing_to_guests_and_sends_signed_in_users_home(): void
    {
        $this->get('/')->assertOk()->assertViewIs('landing');

        $this->signIn();

        $this->get('/')->assertRedirect(route('inicio'));
    }

    public function test_internal_areas_require_signing_in(): void
    {
        foreach (['inicio', 'mensagens.index', 'clientes.index', 'mais.configuracoes', 'entrevista'] as $route) {
            $this->get(route($route))->assertRedirect(route('entrar'));
        }

        $this->signIn();

        $this->get(route('inicio'))->assertOk();
    }

    public function test_signed_in_users_skip_the_entry_pages(): void
    {
        $this->signIn();

        foreach (['boas-vindas', 'entrar', 'cadastro', 'senha.recuperar'] as $route) {
            $this->get(route($route))->assertRedirect(route('inicio'));
        }
    }

    public function test_login_page_renders_with_recovery_and_signup_links(): void
    {
        $this->get(route('entrar'))
            ->assertOk()
            ->assertSee('Que bom te ver de novo')
            ->assertSee('Continuar conectado neste aparelho')
            ->assertSee(route('senha.recuperar'), false)
            ->assertSee(route('cadastro'), false)
            ->assertDontSee('Usar conta de demonstração');
    }

    public function test_login_requires_email_and_password(): void
    {
        Livewire::test('pages::auth.login')
            ->set('email', 'maycon')
            ->call('login')
            ->assertHasErrors(['email' => 'email', 'password' => 'required'])
            ->assertNoRedirect();

        $this->assertGuest();
    }

    public function test_login_with_wrong_password_does_not_sign_in(): void
    {
        User::factory()->create(['email' => 'ana@exemplo.com.br', 'password' => 'senha-certa-1']);

        Livewire::test('pages::auth.login')
            ->set('email', 'ana@exemplo.com.br')
            ->set('password', 'senha-errada')
            ->call('login')
            ->assertHasErrors('email')
            ->assertSee('E-mail ou senha não conferem.')
            ->assertNoRedirect();

        $this->assertGuest();
    }

    public function test_account_without_password_cannot_sign_in_with_a_password(): void
    {
        User::factory()->withoutPassword()->create(['email' => 'social@exemplo.com.br']);

        Livewire::test('pages::auth.login')
            ->set('email', 'social@exemplo.com.br')
            ->set('password', 'qualquer-coisa')
            ->call('login')
            ->assertHasErrors('email');

        $this->assertGuest();
    }

    public function test_login_signs_in_and_goes_home(): void
    {
        $user = User::factory()->create(['email' => 'ana@exemplo.com.br', 'password' => 'senha-certa-1']);

        Livewire::test('pages::auth.login')
            ->set('email', 'Ana@Exemplo.com.br')
            ->set('password', 'senha-certa-1')
            ->call('login')
            ->assertHasNoErrors()
            ->assertRedirect(route('inicio'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_login_returns_to_the_page_the_user_tried_to_open(): void
    {
        User::factory()->create(['email' => 'ana@exemplo.com.br', 'password' => 'senha-certa-1']);

        $this->get(route('clientes.index'))->assertRedirect(route('entrar'));

        Livewire::test('pages::auth.login')
            ->set('email', 'ana@exemplo.com.br')
            ->set('password', 'senha-certa-1')
            ->call('login')
            ->assertRedirect(route('clientes.index'));
    }

    public function test_login_is_blocked_for_a_minute_after_five_wrong_attempts(): void
    {
        User::factory()->create(['email' => 'ana@exemplo.com.br', 'password' => 'senha-certa-1']);

        $login = Livewire::test('pages::auth.login')->set('email', 'ana@exemplo.com.br');

        foreach (range(1, 5) as $attempt) {
            $login->set('password', 'errada-'.$attempt)->call('login')->assertSee('E-mail ou senha não conferem.');
        }

        $login->set('password', 'senha-certa-1')
            ->call('login')
            ->assertHasErrors('email')
            ->assertSee('Muitas tentativas.')
            ->assertNoRedirect();

        $this->assertGuest();
    }

    public function test_forgot_password_sends_the_link_in_portuguese(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'ana@exemplo.com.br']);

        Livewire::test('pages::auth.forgot-password')
            ->call('sendLink')
            ->assertHasErrors(['email' => 'required'])
            ->set('email', 'Ana@Exemplo.com.br')
            ->call('sendLink')
            ->assertHasNoErrors()
            ->assertSet('sent', true)
            ->assertSee('Confira seu e-mail')
            ->call('useAnotherEmail')
            ->assertSet('sent', false)
            ->assertSet('email', '');

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user): bool {
            $mail = $notification->toMail($user);

            return $mail->subject === 'Crie uma nova senha'
                && $mail->actionText === 'Criar nova senha'
                && str_starts_with($mail->actionUrl, route('senha.redefinir', $notification->token));
        });
    }

    public function test_forgot_password_does_not_reveal_unknown_emails(): void
    {
        Notification::fake();

        Livewire::test('pages::auth.forgot-password')
            ->set('email', 'ninguem@exemplo.com.br')
            ->call('sendLink')
            ->assertHasNoErrors()
            ->assertSet('sent', true);

        Notification::assertNothingSent();
    }

    public function test_forgot_password_is_limited(): void
    {
        Notification::fake();

        $page = Livewire::test('pages::auth.forgot-password')->set('email', 'ninguem@exemplo.com.br');

        foreach (range(1, 5) as $attempt) {
            $page->call('sendLink')->assertHasNoErrors()->set('sent', false);
        }

        $page->call('sendLink')->assertHasErrors('email')->assertSee('Muitos pedidos seguidos.');
    }

    public function test_reset_password_page_opens_from_the_email_link(): void
    {
        $this->get(route('senha.redefinir', ['token' => 'abc', 'email' => 'ana@exemplo.com.br']))
            ->assertOk()
            ->assertSee('Crie uma nova senha')
            ->assertSee('ana@exemplo.com.br');
    }

    public function test_reset_password_changes_the_password_and_goes_to_login(): void
    {
        $user = User::factory()->create(['email' => 'ana@exemplo.com.br', 'password' => 'senha-antiga-1']);
        $token = Password::createToken($user);

        Livewire::withQueryParams(['email' => 'ana@exemplo.com.br'])
            ->test('pages::auth.reset-password', ['token' => $token])
            ->assertSet('email', 'ana@exemplo.com.br')
            ->set('password', 'senha-nova-123')
            ->set('password_confirmation', 'senha-nova-123')
            ->call('resetPassword')
            ->assertHasNoErrors()
            ->assertRedirect(route('entrar'));

        $this->assertTrue(Hash::check('senha-nova-123', $user->fresh()->password));
        $this->get(route('entrar'))->assertSee('Sua senha foi trocada');
    }

    public function test_reset_password_rejects_an_invalid_link(): void
    {
        $user = User::factory()->create(['email' => 'ana@exemplo.com.br', 'password' => 'senha-antiga-1']);

        Livewire::test('pages::auth.reset-password', ['token' => 'link-falso'])
            ->set('email', 'ana@exemplo.com.br')
            ->set('password', 'senha-nova-123')
            ->set('password_confirmation', 'senha-nova-123')
            ->call('resetPassword')
            ->assertHasErrors('email')
            ->assertSee('Este link não vale mais.')
            ->assertNoRedirect();

        $this->assertTrue(Hash::check('senha-antiga-1', $user->fresh()->password));
    }

    public function test_registration_does_not_advance_with_invalid_data(): void
    {
        Livewire::test('pages::auth.register')
            ->assertSee('Passo 1 de 4')
            ->set('name', 'Jo')
            ->set('phone', '1999876')
            ->set('email', 'joao@')
            ->call('nextStep')
            ->assertHasErrors(['name' => 'min', 'phone', 'email' => 'email'])
            ->assertSee('Informe o WhatsApp com DDD')
            ->assertSet('step', 1);
    }

    public function test_registration_does_not_accept_an_email_already_in_use(): void
    {
        User::factory()->create(['email' => 'ana@exemplo.com.br']);

        Livewire::test('pages::auth.register')
            ->set('name', 'Ana Paula Costa')
            ->set('phone', '(11) 98765-4321')
            ->set('email', 'ANA@exemplo.com.br')
            ->call('nextStep')
            ->assertHasErrors(['email' => 'unique'])
            ->assertSee('Já existe uma conta com este e-mail.')
            ->assertSet('step', 1);
    }

    public function test_registration_requires_matching_passwords(): void
    {
        Livewire::test('pages::auth.register')
            ->set('step', 2)
            ->set('password', 'senha-forte-1')
            ->set('password_confirmation', 'outra-senha-1')
            ->call('nextStep')
            ->assertHasErrors(['password' => 'confirmed'])
            ->assertSet('step', 2);
    }

    public function test_registration_asks_for_activity_when_other_is_chosen(): void
    {
        Livewire::test('pages::auth.register')
            ->set('step', 3)
            ->set('businessName', 'Ana Instalações')
            ->set('activity', 'outra')
            ->assertSee('Qual é a sua atividade?')
            ->call('nextStep')
            ->assertHasErrors(['otherActivity' => 'required'])
            ->set('activity', 'Atividade inexistente')
            ->call('nextStep')
            ->assertHasErrors(['activity' => 'in']);
    }

    public function test_previous_step_goes_back_without_losing_data(): void
    {
        Livewire::test('pages::auth.register')
            ->set('step', 3)
            ->set('name', 'Ana Paula Costa')
            ->call('previousStep')
            ->assertSet('step', 2)
            ->assertSet('name', 'Ana Paula Costa')
            ->call('previousStep')
            ->call('previousStep')
            ->assertSet('step', 1);
    }

    public function test_skipping_steps_does_not_create_an_account(): void
    {
        Livewire::test('pages::auth.register')
            ->set('step', 4)
            ->set('city', 'São Paulo - SP')
            ->call('nextStep')
            ->assertHasErrors(['name' => 'required'])
            ->assertSet('step', 1);

        $this->assertDatabaseCount('users', 0);
        $this->assertGuest();
    }

    public function test_full_registration_creates_user_and_organization_and_signs_in(): void
    {
        Livewire::test('pages::auth.register')
            ->set('name', 'Ana Paula Costa')
            ->set('phone', '(11) 98765-4321')
            ->set('email', 'Ana@Exemplo.com.br')
            ->call('nextStep')
            ->assertHasNoErrors()
            ->assertSet('step', 2)
            ->set('password', 'senha-forte-1')
            ->set('password_confirmation', 'senha-forte-1')
            ->call('nextStep')
            ->assertSet('step', 3)
            ->set('businessName', 'Ana Elétrica')
            ->set('activity', 'Eletricista')
            ->call('nextStep')
            ->assertSet('step', 4)
            ->assertSee('Criar conta')
            ->set('city', 'São Paulo - SP')
            ->call('nextStep')
            ->assertHasNoErrors()
            ->assertSet('step', 5)
            ->assertSet('password', '')
            ->assertSee('Tudo pronto, Ana!')
            ->assertSee('Começar entrevista')
            ->assertSee(route('entrevista'), false);

        $user = User::query()->sole();
        $organization = Organization::query()->sole();

        $this->assertAuthenticatedAs($user);
        $this->assertSame('ana@exemplo.com.br', $user->email);
        $this->assertSame('Ana Paula Costa', $user->name);
        $this->assertTrue(Hash::check('senha-forte-1', $user->password));
        $this->assertTrue($user->organization->is($organization));

        $this->assertSame('Ana Elétrica', $organization->name);
        $this->assertSame('Ana Paula Costa', $organization->owner_name);
        $this->assertSame('Eletricista', $organization->activity);
        $this->assertSame('São Paulo - SP', $organization->city);
        $this->assertSame('São Paulo - SP', $organization->region);
        $this->assertSame('(11) 98765-4321', $organization->phone);
        $this->assertSame('ana@exemplo.com.br', $organization->email);

        $profile = app(BusinessRepository::class)->profile();
        $this->assertSame('Ana', $profile['owner_first_name']);
        $this->assertSame('Ana Elétrica', $profile['business_name']);
    }

    public function test_registered_business_appears_in_internal_areas(): void
    {
        Livewire::test('pages::auth.register')
            ->set('name', 'Ana Paula Costa')
            ->set('phone', '(11) 98765-4321')
            ->set('email', 'ana@exemplo.com.br')
            ->set('password', 'senha-forte-1')
            ->set('password_confirmation', 'senha-forte-1')
            ->set('businessName', 'Ana Elétrica')
            ->set('activity', 'Eletricista')
            ->set('city', 'São Paulo - SP')
            ->set('step', 4)
            ->call('nextStep')
            ->assertSet('step', 5);

        $this->get(route('inicio'))->assertOk()->assertSee('Ana Paula Costa');
        $this->get('/')->assertRedirect(route('inicio'));
    }

    public function test_sidebar_has_a_sign_out_button(): void
    {
        $this->signIn();

        $this->get(route('inicio'))
            ->assertOk()
            ->assertSee('data-sign-out', false)
            ->assertSee(route('sair'), false);
    }

    public function test_sign_out_route_ends_the_session_and_goes_to_welcome(): void
    {
        $this->signIn();

        $this->post(route('sair'))->assertRedirect(route('boas-vindas'));

        $this->assertGuest();
        $this->get(route('inicio'))->assertRedirect(route('entrar'));
    }

    public function test_sign_out_route_is_only_for_signed_in_users(): void
    {
        $this->post(route('sair'))->assertRedirect(route('entrar'));
    }
}
