<?php

namespace Tests\Feature;

use App\Http\Controllers\SocialAuthController;
use App\Models\User;
use App\Support\Demo\BusinessRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Revisão de segurança da autenticação: limites de tentativa, outros aparelhos ao trocar a senha,
 * pedido de ligar conta esquecido no aparelho, e-mail repetido e textos em português.
 */
class AuthSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.google.client_id' => 'google-client-id',
            'services.google.client_secret' => 'google-client-secret',
        ]);
    }

    public function test_wrong_current_password_is_limited_when_changing_the_password(): void
    {
        $user = $this->signIn(User::factory()->create(['password' => 'senha-antiga-1']));

        $component = Livewire::test('pages::more.sign-in-methods')
            ->set('password', 'nova-senha-123')
            ->set('password_confirmation', 'nova-senha-123');

        foreach (range(1, 5) as $attempt) {
            $component->set('current_password', 'errada-'.$attempt)
                ->call('savePassword')
                ->assertHasErrors(['current_password']);
        }

        $component->set('current_password', 'senha-antiga-1')
            ->call('savePassword')
            ->assertSee('Muitas tentativas. Espere');

        $this->assertTrue(Hash::check('senha-antiga-1', $user->refresh()->password));
    }

    public function test_changing_the_password_keeps_this_device_and_signs_out_the_others(): void
    {
        $user = $this->signIn(User::factory()->create(['password' => 'senha-antiga-1']));
        $oldPasswordHash = $user->password;
        $oldRememberToken = $user->remember_token;

        Livewire::test('pages::more.sign-in-methods')
            ->set('current_password', 'senha-antiga-1')
            ->set('password', 'nova-senha-123')
            ->set('password_confirmation', 'nova-senha-123')
            ->call('savePassword')
            ->assertHasNoErrors()
            ->assertRedirect(route('mais.acesso'));

        $this->assertAuthenticatedAs($user);
        $this->assertNotSame($oldRememberToken, $user->refresh()->remember_token);

        // Outro aparelho, cuja sessão guardou a senha antiga, sai da conta na próxima página.
        $this->withSession(['password_hash_web' => $oldPasswordHash])
            ->get(route('inicio'))
            ->assertRedirect(route('entrar'));
    }

    public function test_session_with_the_current_password_stays_signed_in(): void
    {
        $user = $this->signIn(User::factory()->create(['password' => 'senha-de-hoje-1']));

        $this->withSession(['password_hash_web' => $user->password])
            ->get(route('inicio'))
            ->assertOk();
    }

    public function test_starting_a_social_sign_in_discards_a_pending_apple_link(): void
    {
        $this->withCookie(SocialAuthController::LINK_COOKIE, '1|apple|'.now()->addMinutes(5)->getTimestamp())
            ->get(route('entrar.social', 'google'))
            ->assertRedirect()
            ->assertCookieExpired(SocialAuthController::LINK_COOKIE);
    }

    public function test_signing_out_discards_a_pending_apple_link(): void
    {
        $this->signIn();

        Livewire::test('pages::more.index')->call('signOut')->assertRedirect(route('boas-vindas'));

        $queued = Cookie::queued(SocialAuthController::LINK_COOKIE);
        $this->assertNotNull($queued);
        $this->assertLessThan(time(), $queued->getExpiresTime());
        $this->assertGuest();
    }

    public function test_social_sign_in_is_rate_limited(): void
    {
        foreach (range(1, 20) as $attempt) {
            $this->get(route('entrar.social', 'google'))->assertRedirect();
        }

        $this->get(route('entrar.social', 'google'))->assertTooManyRequests();
    }

    public function test_too_many_accounts_from_the_same_address_are_refused(): void
    {
        foreach (range(1, 5) as $attempt) {
            RateLimiter::hit('cadastro|127.0.0.1', 3600);
        }

        Livewire::test('pages::auth.register')
            ->set('name', 'Ana Paula Costa')
            ->set('phone', '(11) 98765-4321')
            ->set('email', 'ana@exemplo.com.br')
            ->set('password', 'senha-forte-1')
            ->set('password_confirmation', 'senha-forte-1')
            ->set('businessName', 'Ana Climatização')
            ->set('activity', BusinessRepository::ACTIVITIES[0])
            ->set('city', 'São Paulo - SP')
            ->set('step', 4)
            ->call('nextStep')
            ->assertHasErrors(['city'])
            ->assertSee('Muitas contas criadas daqui em pouco tempo.');

        $this->assertDatabaseCount('users', 0);
        $this->assertGuest();
    }

    public function test_completing_the_profile_refuses_an_email_in_use_with_other_letter_case(): void
    {
        User::factory()->create(['email' => 'bruno@example.com']);
        $user = User::factory()->create(['email' => null, 'name' => 'Bruno']);
        $user->organization->update(['pending_profile' => true]);
        $this->signIn($user);

        Livewire::test('pages::auth.complete-profile')
            ->set('email', 'Bruno@Example.COM')
            ->set('businessName', 'Bruno Pinturas')
            ->set('activity', BusinessRepository::ACTIVITIES[0])
            ->set('city', 'Campinas - SP')
            ->set('phone', '(19) 99876-5432')
            ->call('save')
            ->assertHasErrors(['email' => 'unique'])
            ->assertSet('finished', false);

        $this->assertNull($user->refresh()->email);
    }

    public function test_messages_used_by_sign_in_are_in_portuguese(): void
    {
        $this->assertSame('Já existe um cadastro com este e-mail.', __('validation.unique', ['attribute' => 'e-mail']));
        $this->assertStringContainsString('senha que você usa hoje', __('validation.current_password'));
        $this->assertStringContainsString('não vale mais', __('passwords.token'));
        $this->assertStringContainsString('Espere 30 segundos', __('auth.throttle', ['seconds' => 30]));
    }
}
