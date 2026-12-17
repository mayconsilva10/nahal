<?php

namespace Tests\Feature;

use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Laravel\Socialite\Socialite;
use Laravel\Socialite\Two\User as ProviderUser;
use Livewire\Livewire;
use Tests\TestCase;

class SignInMethodsTest extends TestCase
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
     * @param  array<string, mixed>  $attributes
     */
    private function fakeProviderUser(string $provider, array $attributes = []): void
    {
        Socialite::fake($provider, ProviderUser::fake(array_merge([
            'id' => $provider.'-999',
            'name' => 'Ana Souza',
            'email' => 'ana.'.$provider.'@example.com',
            'avatar' => 'https://example.com/ana.jpg',
            'email_verified' => true,
        ], $attributes)));
    }

    public function test_page_requires_sign_in(): void
    {
        $this->get(route('mais.acesso'))->assertRedirect(route('entrar'));
        $this->get(route('mais.acesso.ligar', 'google'))->assertRedirect(route('entrar'));
    }

    public function test_page_lists_linked_and_available_accounts(): void
    {
        $user = $this->signIn();
        SocialAccount::factory()->for($user)->create(['provider' => 'google', 'email' => 'ana@gmail.com']);

        $this->get(route('mais.acesso'))
            ->assertOk()
            ->assertSee('<title>Como você entra · ServiceFlow</title>', false)
            ->assertSeeInOrder(['Google', 'Ligado: ana@gmail.com', 'Facebook', 'Não ligado', 'Apple', 'Não ligado'])
            ->assertSee('href="'.route('mais.acesso.ligar', 'facebook').'"', false)
            ->assertSee('href="'.route('mais.acesso.ligar', 'apple').'"', false)
            ->assertDontSee('href="'.route('mais.acesso.ligar', 'google').'"', false)
            ->assertSee('Trocar senha');
    }

    public function test_provider_without_credentials_is_hidden_unless_already_linked(): void
    {
        config(['services.facebook.client_secret' => null, 'services.apple.private_key' => null]);
        $user = $this->signIn();
        SocialAccount::factory()->for($user)->create(['provider' => 'apple']);

        $this->get(route('mais.acesso'))
            ->assertOk()
            ->assertDontSee('data-provider="facebook"', false)
            ->assertSee('data-provider="apple"', false)
            ->assertDontSee('href="'.route('mais.acesso.ligar', 'apple').'"', false);

        $this->get(route('mais.acesso.ligar', 'facebook'))->assertNotFound();
    }

    public function test_signed_in_user_links_a_google_account(): void
    {
        $user = $this->signIn(User::factory()->create(['avatar_url' => null]));
        $this->fakeProviderUser('google');

        $this->get(route('mais.acesso.ligar', 'google'))->assertRedirect('https://socialite.fake/google/authorize');

        $this->get(route('entrar.social.retorno', 'google'))
            ->assertRedirect(route('mais.acesso'))
            ->assertSessionHas('status', 'Pronto! Agora você também pode entrar com o Google.');

        $this->assertAuthenticatedAs($user);
        $this->assertSame(1, User::count());
        $this->assertDatabaseHas('social_accounts', ['user_id' => $user->id, 'provider' => 'google', 'provider_user_id' => 'google-999', 'email' => 'ana.google@example.com']);
        $this->assertSame('https://example.com/ana.jpg', $user->refresh()->avatar_url);
    }

    public function test_linking_an_account_used_by_someone_else_is_refused(): void
    {
        $other = User::factory()->create();
        SocialAccount::factory()->for($other)->create(['provider' => 'facebook', 'provider_user_id' => 'facebook-999']);
        $user = $this->signIn();
        $this->fakeProviderUser('facebook');

        $this->get(route('mais.acesso.ligar', 'facebook'));
        $this->get(route('entrar.social.retorno', 'facebook'))
            ->assertRedirect(route('mais.acesso'))
            ->assertSessionHas('error', 'Esta conta Facebook já é usada por outra conta do ServiceFlow. Entre com ela ou use outra conta Facebook.');

        $this->assertAuthenticatedAs($user);
        $this->assertSame(0, $user->socialAccounts()->count());
        $this->assertSame($other->id, SocialAccount::where('provider_user_id', 'facebook-999')->value('user_id'));
    }

    public function test_a_second_account_of_the_same_provider_is_refused(): void
    {
        $user = $this->signIn();
        SocialAccount::factory()->for($user)->create(['provider' => 'google', 'provider_user_id' => 'google-111']);
        $this->fakeProviderUser('google');

        $this->get(route('mais.acesso.ligar', 'google'));
        $this->get(route('entrar.social.retorno', 'google'))
            ->assertRedirect(route('mais.acesso'))
            ->assertSessionHas('error');

        $this->assertSame(['google-111'], $user->socialAccounts()->pluck('provider_user_id')->all());
    }

    public function test_cancelling_while_linking_returns_to_the_page(): void
    {
        $user = $this->signIn();

        $this->get(route('mais.acesso.ligar', 'google'));
        $this->get(route('entrar.social.retorno', ['provider' => 'google', 'error' => 'access_denied']))
            ->assertRedirect(route('mais.acesso'))
            ->assertSessionHas('error', 'A conta não foi ligada. Quando quiser, é só tentar de novo.');

        $this->assertAuthenticatedAs($user);
        $this->assertSame(0, $user->socialAccounts()->count());
    }

    public function test_signed_in_return_without_a_link_request_does_not_link(): void
    {
        $user = $this->signIn();
        $this->fakeProviderUser('google');

        $this->get(route('entrar.social.retorno', 'google'))->assertRedirect(route('inicio'));

        $this->assertSame(0, SocialAccount::count());
        $this->assertAuthenticatedAs($user);
    }

    public function test_linking_apple_sets_a_short_lived_cookie(): void
    {
        $this->signIn();

        $response = $this->get(route('mais.acesso.ligar', 'apple'));

        $this->assertStringStartsWith('https://appleid.apple.com/auth/authorize', $response->headers->get('Location'));
        $response->assertCookie('social_link');
        $response->assertCookie('socialite_apple_nonce');
    }

    public function test_apple_post_links_the_account_of_the_cookie_and_keeps_the_person_signed_in(): void
    {
        $user = User::factory()->create();
        $this->fakeProviderUser('apple', ['email_verified' => 'true']);

        $this->withCookie('social_link', $user->id.'|apple|'.now()->addMinutes(5)->getTimestamp())
            ->post(route('entrar.social.retorno.apple'), ['code' => 'apple-code'])
            ->assertRedirect(route('mais.acesso'))
            ->assertSessionHas('status', 'Pronto! Agora você também pode entrar com a Apple.');

        $this->assertAuthenticatedAs($user);
        $this->assertSame(1, User::count());
        $this->assertDatabaseHas('social_accounts', ['user_id' => $user->id, 'provider' => 'apple']);
    }

    public function test_expired_apple_link_cookie_is_ignored(): void
    {
        $user = User::factory()->create();
        $this->fakeProviderUser('apple', ['email_verified' => 'true']);

        $this->withCookie('social_link', $user->id.'|apple|'.now()->subMinute()->getTimestamp())
            ->post(route('entrar.social.retorno.apple'), ['code' => 'apple-code'])
            ->assertRedirect(route('cadastro.completar'));

        $this->assertSame(0, $user->socialAccounts()->count());
        $this->assertNotSame($user->id, Auth::id());
    }

    public function test_disconnecting_is_allowed_when_another_way_to_sign_in_remains(): void
    {
        $user = $this->signIn();
        SocialAccount::factory()->for($user)->create(['provider' => 'google']);

        Livewire::test('pages::more.sign-in-methods')
            ->call('disconnect', 'google')
            ->assertRedirect(route('mais.acesso'));

        $this->assertSame(0, $user->socialAccounts()->count());
    }

    public function test_the_last_way_to_sign_in_cannot_be_disconnected(): void
    {
        $user = $this->signIn(User::factory()->withoutPassword()->create());
        SocialAccount::factory()->for($user)->create(['provider' => 'google']);

        Livewire::test('pages::more.sign-in-methods')
            ->assertSee('Não dá para desligar agora')
            ->call('disconnect', 'google');

        $this->assertSame(1, $user->socialAccounts()->count());
        $this->assertSame('Este é o único jeito de entrar na sua conta. Crie uma senha antes de desligar.', session('error'));
    }

    public function test_without_password_one_of_two_social_accounts_can_be_disconnected(): void
    {
        $user = $this->signIn(User::factory()->withoutPassword()->create());
        SocialAccount::factory()->for($user)->create(['provider' => 'google']);
        SocialAccount::factory()->for($user)->create(['provider' => 'apple']);

        Livewire::test('pages::more.sign-in-methods')->call('disconnect', 'apple');

        $this->assertSame(['google'], $user->socialAccounts()->pluck('provider')->all());
    }

    public function test_another_users_account_is_never_disconnected(): void
    {
        $other = User::factory()->create();
        SocialAccount::factory()->for($other)->create(['provider' => 'google']);
        $this->signIn();

        Livewire::test('pages::more.sign-in-methods')->call('disconnect', 'google');

        $this->assertSame(1, $other->socialAccounts()->count());
    }

    public function test_social_only_user_creates_a_password_and_can_sign_in_with_it(): void
    {
        $user = $this->signIn(User::factory()->withoutPassword()->create(['email' => 'ana@example.com']));
        SocialAccount::factory()->for($user)->create(['provider' => 'google']);

        Livewire::test('pages::more.sign-in-methods')
            ->assertSee('Você ainda não tem senha')
            ->assertDontSee('Senha de hoje')
            ->set('password', 'nova-senha-123')
            ->set('password_confirmation', 'nova-senha-123')
            ->call('savePassword')
            ->assertHasNoErrors()
            ->assertRedirect(route('mais.acesso'));

        $this->assertTrue(Auth::validate(['email' => 'ana@example.com', 'password' => 'nova-senha-123']));
        $this->assertTrue($user->refresh()->canDisconnectSocialAccount());
    }

    public function test_changing_the_password_requires_the_current_one(): void
    {
        $user = $this->signIn(User::factory()->create(['password' => 'senha-antiga-1']));

        Livewire::test('pages::more.sign-in-methods')
            ->set('current_password', 'errada-123')
            ->set('password', 'nova-senha-123')
            ->set('password_confirmation', 'nova-senha-123')
            ->call('savePassword')
            ->assertHasErrors(['current_password'])
            ->set('current_password', 'senha-antiga-1')
            ->set('password_confirmation', 'diferente-123')
            ->call('savePassword')
            ->assertHasErrors(['password' => 'confirmed'])
            ->set('password_confirmation', 'nova-senha-123')
            ->call('savePassword')
            ->assertHasNoErrors();

        $this->assertTrue(Hash::check('nova-senha-123', $user->refresh()->password));
    }

    public function test_more_shows_name_photo_and_sign_out(): void
    {
        $this->signIn(User::factory()->create(['name' => 'Ana Souza', 'avatar_url' => 'https://example.com/ana.jpg']));

        $this->get(route('mais'))
            ->assertOk()
            ->assertSee('Ana Souza')
            ->assertSee('src="https://example.com/ana.jpg"', false)
            ->assertSee('href="'.route('mais.acesso').'"', false)
            ->assertSee('Sair da conta');

        Livewire::test('pages::more.index')->call('signOut')->assertRedirect(route('boas-vindas'));

        $this->assertGuest();
    }
}
