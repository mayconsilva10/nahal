<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\SocialAccount;
use App\Models\User;
use App\Support\Demo\BusinessRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as GoogleUser;
use Livewire\Livewire;
use Tests\TestCase;

class SocialSignInTest extends TestCase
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

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function fakeGoogleUser(array $attributes = []): void
    {
        Socialite::fake('google', GoogleUser::fake(array_merge([
            'id' => 'google-123',
            'name' => 'Ana Souza',
            'email' => 'ana@example.com',
            'avatar' => 'https://example.com/ana.jpg',
            'email_verified' => true,
        ], $attributes)));
    }

    public function test_google_button_appears_on_login_and_registration_when_configured(): void
    {
        $this->get(route('entrar'))
            ->assertOk()
            ->assertSee('Continuar com o Google')
            ->assertSee('href="'.route('entrar.social', 'google').'"', false);

        $this->get(route('cadastro'))->assertOk()->assertSee('Continuar com o Google');
    }

    public function test_google_button_is_hidden_without_credentials(): void
    {
        config(['services.google.client_id' => null]);

        $this->get(route('entrar'))->assertOk()->assertDontSee('Continuar com o Google');
        $this->get(route('cadastro'))->assertOk()->assertDontSee('Continuar com o Google');
        $this->get(route('entrar.social', 'google'))->assertNotFound();
        $this->get(route('entrar.social.retorno', 'google'))->assertNotFound();
    }

    public function test_unknown_provider_has_no_route(): void
    {
        $this->get('/entrar/twitter')->assertNotFound();
    }

    public function test_redirects_to_google(): void
    {
        Socialite::fake('google');

        $this->get(route('entrar.social', 'google'))->assertRedirect('https://socialite.fake/google/authorize');
    }

    public function test_new_google_account_creates_user_and_asks_for_the_business(): void
    {
        $this->fakeGoogleUser();

        $this->get(route('entrar.social.retorno', 'google'))->assertRedirect(route('cadastro.completar'));

        $user = User::where('email', 'ana@example.com')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertNull($user->password);
        $this->assertNotNull($user->email_verified_at);
        $this->assertSame('https://example.com/ana.jpg', $user->avatar_url);
        $this->assertTrue($user->organization->pending_profile);
        $this->assertDatabaseHas('social_accounts', ['user_id' => $user->id, 'provider' => 'google', 'provider_user_id' => 'google-123']);
    }

    public function test_new_google_account_keeps_the_browser_language(): void
    {
        $this->fakeGoogleUser();

        $this->get(route('entrar.social.retorno', 'google'), ['Accept-Language' => 'es-CO,es;q=0.9']);

        $user = User::where('email', 'ana@example.com')->firstOrFail();
        $this->assertSame('es', $user->locale);
        $this->assertSame('es', $user->organization->assistant_locale);
    }

    public function test_completing_the_business_profile_saves_the_chosen_country(): void
    {
        $user = User::factory()->for(Organization::factory()->create(['pending_profile' => true]))->create(['locale' => 'es']);
        $this->signIn($user);
        app()->setLocale('es');

        Livewire::test('pages::auth.complete-profile')
            ->assertSet('country', '')
            ->assertSee('Colombia')
            ->set('businessName', 'Ana Eléctrica')
            ->set('activity', __(BusinessRepository::ACTIVITIES[0]))
            ->set('city', 'Bogotá')
            ->set('phone', '300 123 4567')
            ->call('save')
            ->assertHasErrors(['country'])
            ->set('country', 'CO')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('finished', true);

        $organization = $user->organization->refresh();
        $this->assertSame('CO', $organization->country);
        $this->assertSame('USD', $organization->currency);
        $this->assertSame('America/Bogota', $organization->timezone);
        $this->assertSame('es', $organization->assistant_locale);
    }

    public function test_pending_business_profile_blocks_internal_areas(): void
    {
        $this->fakeGoogleUser();
        $this->get(route('entrar.social.retorno', 'google'));

        $this->get(route('inicio'))->assertRedirect(route('cadastro.completar'));
        $this->get(route('clientes.index'))->assertRedirect(route('cadastro.completar'));
        $this->get(route('cadastro.completar'))->assertOk()->assertSee('Falta pouco, Ana!');
    }

    public function test_completing_the_business_profile_releases_the_app(): void
    {
        $this->fakeGoogleUser();
        $this->get(route('entrar.social.retorno', 'google'));
        $this->app->forgetScopedInstances();

        Livewire::test('pages::auth.complete-profile')
            ->set('businessName', 'Ana Elétrica')
            ->set('activity', BusinessRepository::ACTIVITIES[0])
            ->set('city', 'Campinas - SP')
            ->set('phone', '(19) 99876-5432')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('finished', true)
            ->assertSee('Tudo pronto, Ana!');

        $organization = Organization::where('name', 'Ana Elétrica')->firstOrFail();
        $this->assertFalse($organization->pending_profile);
        $this->assertSame('Campinas - SP', $organization->city);
        $this->assertSame('(19) 99876-5432', $organization->phone);

        $this->get(route('inicio'))->assertOk();
        $this->get(route('cadastro.completar'))->assertRedirect(route('inicio'));
    }

    public function test_complete_profile_validates_the_fields(): void
    {
        $this->signIn(Organization::factory()->create(['pending_profile' => true]));

        Livewire::test('pages::auth.complete-profile')
            ->set('businessName', '')
            ->set('phone', '1999')
            ->call('save')
            ->assertHasErrors(['businessName', 'activity', 'city', 'phone'])
            ->assertSet('finished', false);
    }

    public function test_verified_google_email_links_to_the_existing_account(): void
    {
        $user = User::factory()->create(['email' => 'ana@example.com', 'email_verified_at' => null]);

        $this->fakeGoogleUser(['email' => 'ANA@example.com']);

        $this->get(route('entrar.social.retorno', 'google'))->assertRedirect(route('inicio'));

        $this->assertAuthenticatedAs($user);
        $this->assertSame(1, User::count());
        $this->assertSame(1, $user->socialAccounts()->where('provider', 'google')->count());
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertNotNull($user->fresh()->password);
    }

    public function test_unverified_google_email_never_joins_an_existing_account(): void
    {
        $user = User::factory()->create(['email' => 'ana@example.com']);

        $this->fakeGoogleUser(['email_verified' => false]);

        $this->get(route('entrar.social.retorno', 'google'))
            ->assertRedirect(route('entrar'))
            ->assertSessionHas('error', fn (string $message): bool => str_contains($message, 'Já existe uma conta com este e-mail'));

        $this->assertGuest();
        $this->assertSame(0, $user->socialAccounts()->count());
    }

    public function test_returning_again_signs_in_the_same_user(): void
    {
        $this->fakeGoogleUser();
        $this->get(route('entrar.social.retorno', 'google'));
        $userId = auth()->id();
        auth()->logout();

        $this->fakeGoogleUser(['email' => 'ana.nova@example.com', 'avatar' => 'https://example.com/nova.jpg']);
        $this->get(route('entrar.social.retorno', 'google'))->assertRedirect(route('cadastro.completar'));

        $this->assertAuthenticatedAs(User::findOrFail($userId));
        $this->assertSame(1, User::count());
        $this->assertSame(1, SocialAccount::count());
        $this->assertDatabaseHas('social_accounts', ['provider_user_id' => 'google-123', 'email' => 'ana.nova@example.com']);
    }

    public function test_returning_user_with_complete_profile_goes_home(): void
    {
        $user = User::factory()->create();
        SocialAccount::factory()->for($user)->create(['provider' => 'google', 'provider_user_id' => 'google-123']);

        $this->fakeGoogleUser(['email' => $user->email]);

        $this->get(route('entrar.social.retorno', 'google'))->assertRedirect(route('inicio'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_cancelling_on_google_returns_to_login_with_a_friendly_message(): void
    {
        $this->get(route('entrar.social.retorno', ['provider' => 'google', 'error' => 'access_denied']))
            ->assertRedirect(route('entrar'))
            ->assertSessionHas('error', 'Você não terminou de entrar com o Google. Quando quiser, é só tentar de novo.');

        $this->assertGuest();
    }

    public function test_google_error_returns_to_login_and_shows_the_message(): void
    {
        Socialite::fake('google', fn () => throw new InvalidStateException);

        $this->get(route('entrar.social.retorno', 'google'))
            ->assertRedirect(route('entrar'))
            ->assertSessionHas('error', 'Não deu certo entrar com o Google. Tente de novo.');

        $this->assertGuest();

        $this->get(route('entrar'))->assertSee('Não deu certo entrar com o Google. Tente de novo.');
    }

    public function test_signed_in_users_do_not_use_the_social_routes(): void
    {
        $this->signIn();

        $this->get(route('entrar.social', 'google'))->assertRedirect(route('inicio'));
    }

    public function test_users_of_other_organizations_stay_isolated_after_google_sign_in(): void
    {
        $other = User::factory()->create(['email' => 'outro@example.com']);

        $this->fakeGoogleUser();
        $this->get(route('entrar.social.retorno', 'google'));

        $this->assertNotSame($other->organization_id, auth()->user()->organization_id);
    }
}
