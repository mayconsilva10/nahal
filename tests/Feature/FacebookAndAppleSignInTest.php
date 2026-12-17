<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\SocialAccount;
use App\Models\User;
use App\Support\Demo\BusinessRepository;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Socialite;
use Laravel\Socialite\Two\User as ProviderUser;
use Livewire\Livewire;
use Tests\TestCase;

class FacebookAndAppleSignInTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.google.client_id' => 'google-client-id',
            'services.google.client_secret' => 'google-client-secret',
            'services.facebook.client_id' => 'facebook-client-id',
            'services.facebook.client_secret' => 'facebook-client-secret',
            'services.apple.client_id' => 'br.com.serviceflow.web',
            'services.apple.client_secret' => null,
            'services.apple.team_id' => 'TEAM123456',
            'services.apple.key_id' => 'KEY1234567',
            'services.apple.private_key' => '/caminho/AuthKey_KEY1234567.p8',
        ]);
    }

    /**
     * Facebook não informa se o e-mail foi verificado.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function fakeFacebookUser(array $attributes = []): void
    {
        Socialite::fake('facebook', ProviderUser::fake(array_merge([
            'id' => 'facebook-123',
            'name' => 'Bruno Lima',
            'email' => 'bruno@example.com',
            'avatar' => 'https://example.com/bruno.jpg',
        ], $attributes)));
    }

    /**
     * Apple manda `email_verified` como texto e só manda o nome no primeiro login.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function fakeAppleUser(array $attributes = []): void
    {
        Socialite::fake('apple', ProviderUser::fake(array_merge([
            'id' => '001234.apple.abc',
            'name' => 'Carla Dias',
            'email' => 'x7k2p9q4@privaterelay.appleid.com',
            'email_verified' => 'true',
            'is_private_email' => 'true',
        ], $attributes)));
    }

    public function test_buttons_appear_in_a_fixed_order_on_login_and_registration(): void
    {
        foreach (['entrar', 'cadastro'] as $route) {
            $this->get(route($route))
                ->assertOk()
                ->assertSeeInOrder(['Continuar com o Google', 'Continuar com o Facebook', 'Continuar com a Apple'])
                ->assertSee('href="'.route('entrar.social', 'facebook').'"', false)
                ->assertSee('href="'.route('entrar.social', 'apple').'"', false);
        }
    }

    public function test_buttons_are_hidden_without_credentials(): void
    {
        config(['services.facebook.client_secret' => null, 'services.apple.private_key' => null]);

        $this->get(route('entrar'))
            ->assertOk()
            ->assertSee('Continuar com o Google')
            ->assertDontSee('Continuar com o Facebook')
            ->assertDontSee('Continuar com a Apple');

        $this->get(route('entrar.social', 'facebook'))->assertNotFound();
        $this->get(route('entrar.social', 'apple'))->assertNotFound();
        $this->post(route('entrar.social.retorno.apple'))->assertNotFound();
    }

    public function test_redirects_to_facebook(): void
    {
        Socialite::fake('facebook');

        $this->get(route('entrar.social', 'facebook'))->assertRedirect('https://socialite.fake/facebook/authorize');
    }

    public function test_new_facebook_account_creates_user_without_trusting_the_email(): void
    {
        $this->fakeFacebookUser();

        $this->get(route('entrar.social.retorno', 'facebook'))->assertRedirect(route('cadastro.completar'));

        $user = User::where('email', 'bruno@example.com')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertNull($user->email_verified_at);
        $this->assertTrue($user->organization->pending_profile);
        $this->assertDatabaseHas('social_accounts', ['user_id' => $user->id, 'provider' => 'facebook', 'provider_user_id' => 'facebook-123']);
    }

    public function test_facebook_email_never_joins_an_existing_account(): void
    {
        $user = User::factory()->create(['email' => 'bruno@example.com']);

        $this->fakeFacebookUser();

        $this->get(route('entrar.social.retorno', 'facebook'))
            ->assertRedirect(route('entrar'))
            ->assertSessionHas('error', fn (string $message): bool => str_contains($message, 'Já existe uma conta com este e-mail'));

        $this->assertGuest();
        $this->assertSame(0, $user->socialAccounts()->count());
    }

    public function test_facebook_account_without_email_asks_for_it_when_completing_the_profile(): void
    {
        $this->fakeFacebookUser(['email' => null]);

        $this->get(route('entrar.social.retorno', 'facebook'))->assertRedirect(route('cadastro.completar'));

        $user = auth()->user();
        $this->assertNull($user->email);
        $this->get(route('cadastro.completar'))->assertOk()->assertSee('Seu e-mail')->assertDontSee('Seu nome');
        $this->app->forgetScopedInstances();

        Livewire::test('pages::auth.complete-profile')
            ->assertSet('asksEmail', true)
            ->set('businessName', 'Bruno Pinturas')
            ->set('activity', BusinessRepository::ACTIVITIES[0])
            ->set('city', 'Campinas - SP')
            ->set('phone', '(19) 99876-5432')
            ->call('save')
            ->assertHasErrors(['email' => 'required'])
            ->set('email', 'Bruno@Example.com')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('finished', true);

        $this->assertSame('bruno@example.com', $user->fresh()->email);
        $this->assertNull($user->fresh()->email_verified_at);
        $this->assertSame('bruno@example.com', $user->organization->fresh()->email);
        $this->get(route('inicio'))->assertOk();
    }

    public function test_email_typed_when_completing_the_profile_cannot_belong_to_another_account(): void
    {
        User::factory()->create(['email' => 'bruno@example.com']);
        $this->fakeFacebookUser(['email' => null]);
        $this->get(route('entrar.social.retorno', 'facebook'));
        $this->app->forgetScopedInstances();

        Livewire::test('pages::auth.complete-profile')
            ->set('email', 'bruno@example.com')
            ->call('save')
            ->assertHasErrors(['email' => 'unique'])
            ->assertSet('finished', false);
    }

    public function test_redirect_to_apple_carries_the_nonce_in_an_encrypted_cookie(): void
    {
        $response = $this->get(route('entrar.social', 'apple'));

        $response->assertRedirect();
        $location = $response->headers->get('Location');
        $this->assertStringStartsWith('https://appleid.apple.com/auth/authorize', $location);
        $this->assertStringContainsString('response_mode=form_post', $location);
        $this->assertStringContainsString('nonce=', $location);
        $this->assertStringNotContainsString('state=', $location);
        $response->assertCookie('socialite_apple_nonce');
    }

    public function test_apple_returns_by_post_outside_csrf_only_on_its_own_route(): void
    {
        $excluded = app(ValidateCsrfToken::class)->getExcludedPaths();

        $this->assertContains('entrar/apple/retorno', $excluded);
        $this->assertNotContains('entrar', $excluded);
        $this->assertNotContains('entrar/*', $excluded);
    }

    public function test_new_apple_account_accepts_the_private_relay_email(): void
    {
        $this->fakeAppleUser();

        $this->post(route('entrar.social.retorno.apple'), ['code' => 'apple-code'])
            ->assertRedirect(route('cadastro.completar'));

        $user = User::where('email', 'x7k2p9q4@privaterelay.appleid.com')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('Carla Dias', $user->name);
        $this->assertNotNull($user->email_verified_at);
        $this->assertDatabaseHas('social_accounts', ['user_id' => $user->id, 'provider' => 'apple', 'provider_user_id' => '001234.apple.abc']);
    }

    public function test_verified_apple_email_links_to_the_existing_account(): void
    {
        $user = User::factory()->create(['email' => 'carla@example.com']);

        $this->fakeAppleUser(['email' => 'carla@example.com']);

        $this->post(route('entrar.social.retorno.apple'), ['code' => 'apple-code'])->assertRedirect(route('inicio'));

        $this->assertAuthenticatedAs($user);
        $this->assertSame(1, User::count());
        $this->assertSame(1, $user->socialAccounts()->where('provider', 'apple')->count());
    }

    public function test_apple_without_name_asks_for_it_when_completing_the_profile(): void
    {
        $this->fakeAppleUser(['name' => null]);

        $this->post(route('entrar.social.retorno.apple'), ['code' => 'apple-code']);

        $this->get(route('cadastro.completar'))->assertOk()->assertSee('Falta pouco!')->assertSee('Seu nome')->assertDontSee('Seu e-mail');
        $this->app->forgetScopedInstances();

        Livewire::test('pages::auth.complete-profile')
            ->set('ownerName', 'Carla Dias')
            ->set('businessName', 'Carla Climatização')
            ->set('activity', BusinessRepository::ACTIVITIES[0])
            ->set('city', 'Campinas - SP')
            ->set('phone', '(19) 99876-5432')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Tudo pronto, Carla!');

        $this->assertSame('Carla Dias', auth()->user()->fresh()->name);
        $this->assertSame('Carla Dias', Organization::where('name', 'Carla Climatização')->firstOrFail()->owner_name);
    }

    public function test_returning_apple_user_without_name_keeps_the_same_account(): void
    {
        $user = User::factory()->create(['name' => 'Carla Dias']);
        SocialAccount::factory()->for($user)->create(['provider' => 'apple', 'provider_user_id' => '001234.apple.abc']);

        $this->fakeAppleUser(['name' => null, 'email' => $user->email]);

        $this->post(route('entrar.social.retorno.apple'), ['code' => 'apple-code'])->assertRedirect(route('inicio'));

        $this->assertAuthenticatedAs($user);
        $this->assertSame('Carla Dias', $user->fresh()->name);
    }

    public function test_cancelling_on_apple_returns_to_login_with_a_friendly_message(): void
    {
        $this->post(route('entrar.social.retorno.apple'), ['error' => 'user_cancelled_authorize'])
            ->assertRedirect(route('entrar'))
            ->assertSessionHas('error', 'Você não terminou de entrar com a Apple. Quando quiser, é só tentar de novo.');

        $this->assertGuest();
    }

    public function test_apple_return_without_the_login_cookie_is_refused(): void
    {
        $this->post(route('entrar.social.retorno.apple'), ['code' => 'apple-code', 'state' => 'qualquer'])
            ->assertRedirect(route('entrar'))
            ->assertSessionHas('error', 'Não deu certo entrar com a Apple. Tente de novo.');

        $this->assertGuest();
        $this->assertSame(0, User::count());
    }

    public function test_users_of_other_organizations_stay_isolated_after_apple_sign_in(): void
    {
        $other = User::factory()->create(['email' => 'outra@example.com']);

        $this->fakeAppleUser();
        $this->post(route('entrar.social.retorno.apple'), ['code' => 'apple-code']);

        $this->assertNotSame($other->organization_id, auth()->user()->organization_id);
    }
}
