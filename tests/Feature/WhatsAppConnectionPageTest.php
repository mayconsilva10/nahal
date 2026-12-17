<?php

namespace Tests\Feature;

use App\Enums\WhatsAppAccountStatus;
use App\Models\Organization;
use App\Models\WhatsAppAccount;
use App\Support\Demo\BusinessRepository;
use App\Support\WhatsApp\AccountConnector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class WhatsAppConnectionPageTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.whatsapp.app_id' => '999',
            'services.whatsapp.app_secret' => 'app-secret',
            'services.whatsapp.config_id' => '777',
        ]);
        $this->organization = Organization::factory()->create(['name' => 'Maycon Climatização']);
        $this->signIn($this->organization);
    }

    public function test_without_a_number_the_page_explains_how_to_connect(): void
    {
        $this->get(route('whatsapp.conexao'))
            ->assertOk()
            ->assertSee('Conecte o WhatsApp do seu negócio')
            ->assertSee('Conectar com o Facebook')
            ->assertSee('Como funciona')
            ->assertDontSee('data-aviso="sem-configuracao"', false);
    }

    public function test_without_the_meta_app_the_user_sees_a_simple_notice_and_no_technical_form(): void
    {
        config(['services.whatsapp.config_id' => null]);

        $this->get(route('whatsapp.conexao'))
            ->assertOk()
            ->assertSee('data-aviso="sem-configuracao"', false)
            ->assertDontSee('data-acao="conectar-facebook"', false)
            ->assertDontSee('Já tenho os dados da API')
            ->assertDontSee('Phone Number ID');
    }

    public function test_technical_form_appears_only_when_enabled_for_support(): void
    {
        config(['services.whatsapp.config_id' => null, 'services.whatsapp.manual_connection' => true]);

        $this->get(route('whatsapp.conexao'))
            ->assertOk()
            ->assertSee('Já tenho os dados da API');
    }

    public function test_manual_connection_is_refused_when_disabled(): void
    {
        Http::fake();

        Livewire::test('pages::whatsapp.connect')
            ->set('phoneNumberId', '3333')
            ->set('businessAccountId', '4444')
            ->set('accessToken', 'EAAG-manual-token-1234567890')
            ->call('connectManually')
            ->assertForbidden();

        Http::assertNothingSent();
        $this->assertDatabaseCount('whatsapp_accounts', 0);
    }

    public function test_signup_offers_connecting_the_whatsapp_business_app_number(): void
    {
        $this->get(route('whatsapp.conexao'))
            ->assertOk()
            ->assertSee("featureType: 'whatsapp_business_app_onboarding'", false)
            ->assertSee('continua funcionando no aplicativo');
    }

    public function test_business_app_number_is_connected_without_registering_and_syncs_the_app_data(): void
    {
        Http::fake([
            'graph.facebook.com/v23.0/oauth/access_token*' => Http::response(['access_token' => 'EAAG-business-token']),
            'graph.facebook.com/v23.0/1111/smb_app_data' => Http::response(['success' => true]),
            'graph.facebook.com/v23.0/1111*' => Http::response(['display_phone_number' => '+55 19 99876-5432', 'verified_name' => 'Maycon Climatização']),
            'graph.facebook.com/v23.0/2222/subscribed_apps' => Http::response(['success' => true]),
        ]);

        Livewire::test('pages::whatsapp.connect')
            ->call('finishEmbeddedSignup', 'meta-code', '1111', '2222', true)
            ->assertRedirect(route('whatsapp.conexao'));

        $this->assertSame(WhatsAppAccountStatus::Connected, WhatsAppAccount::query()->sole()->status);
        Http::assertNotSent(fn (Request $request): bool => str_ends_with($request->url(), '/register'));
        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/1111/smb_app_data') && $request['sync_type'] === 'smb_app_state_sync');
        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/1111/smb_app_data') && $request['sync_type'] === 'history');
    }

    public function test_failed_business_app_sync_still_connects_without_worrying_the_user(): void
    {
        Http::fake([
            'graph.facebook.com/v23.0/oauth/access_token*' => Http::response(['access_token' => 'EAAG-business-token']),
            'graph.facebook.com/v23.0/1111/smb_app_data' => Http::response(['error' => ['message' => 'History sharing declined.', 'code' => 2593109]], 400),
            'graph.facebook.com/v23.0/1111*' => Http::response(['display_phone_number' => '+55 19 99876-5432', 'verified_name' => 'Maycon Climatização']),
            'graph.facebook.com/v23.0/2222/subscribed_apps' => Http::response(['success' => true]),
        ]);

        Livewire::test('pages::whatsapp.connect')
            ->call('finishEmbeddedSignup', 'meta-code', '1111', '2222', true)
            ->assertRedirect(route('whatsapp.conexao'));

        $this->assertDatabaseCount('whatsapp_accounts', 1);
        $this->get(route('whatsapp.conexao'))
            ->assertSee('WhatsApp conectado!')
            ->assertDontSee('History sharing declined');
    }

    public function test_embedded_signup_exchanges_the_code_and_connects_the_number(): void
    {
        Http::fake([
            'graph.facebook.com/v23.0/oauth/access_token*' => Http::response(['access_token' => 'EAAG-business-token']),
            'graph.facebook.com/v23.0/1111/register' => Http::response(['success' => true]),
            'graph.facebook.com/v23.0/1111*' => Http::response(['display_phone_number' => '+55 19 99876-5432', 'verified_name' => 'Maycon Climatização']),
            'graph.facebook.com/v23.0/2222/subscribed_apps' => Http::response(['success' => true]),
        ]);

        Livewire::test('pages::whatsapp.connect')
            ->call('finishEmbeddedSignup', 'meta-code', '1111', '2222')
            ->assertRedirect(route('whatsapp.conexao'));

        $account = WhatsAppAccount::query()->sole();
        $this->assertSame('EAAG-business-token', $account->access_token);
        $this->assertSame('2222', $account->business_account_id);
        $this->assertSame(WhatsAppAccountStatus::Connected, $account->status);
        $this->assertSame('Maycon Climatização', $account->organization->name);

        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/oauth/access_token')
            && $request['client_secret'] === 'app-secret'
            && $request['code'] === 'meta-code');
        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/1111/register')
            && preg_match('/^\d{6}$/', (string) $request['pin']) === 1);
        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/2222/subscribed_apps'));

        $this->get(route('whatsapp.conexao'))
            ->assertSee('WhatsApp conectado!')
            ->assertSee('+55 19 99876-5432')
            ->assertSee('Ir para Mensagens');
    }

    public function test_failed_registration_still_connects_and_warns(): void
    {
        Http::fake([
            'graph.facebook.com/v23.0/oauth/access_token*' => Http::response(['access_token' => 'EAAG-business-token']),
            'graph.facebook.com/v23.0/1111/register' => Http::response(['error' => ['message' => 'Two-step verification PIN mismatch.']], 400),
            'graph.facebook.com/v23.0/1111*' => Http::response(['display_phone_number' => '+55 19 99876-5432', 'verified_name' => 'Maycon Climatização']),
            'graph.facebook.com/v23.0/2222/subscribed_apps' => Http::response(['success' => true]),
        ]);

        Livewire::test('pages::whatsapp.connect')
            ->call('finishEmbeddedSignup', 'meta-code', '1111', '2222')
            ->assertRedirect(route('whatsapp.conexao'));

        $this->assertDatabaseCount('whatsapp_accounts', 1);
        $this->get(route('whatsapp.conexao'))->assertSee('O número não foi registrado na Cloud API');
    }

    public function test_rejected_code_does_not_save_anything(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'This authorization code has expired.', 'code' => 100]], 400)]);

        Livewire::test('pages::whatsapp.connect')
            ->call('finishEmbeddedSignup', 'expired-code', '1111', '2222')
            ->assertNoRedirect()
            ->assertSee('Não foi possível concluir a conexão com a Meta');

        $this->assertDatabaseCount('whatsapp_accounts', 0);
    }

    public function test_embedded_signup_rejects_malformed_identifiers(): void
    {
        Http::fake();

        Livewire::test('pages::whatsapp.connect')
            ->call('finishEmbeddedSignup', 'meta-code', '1111/../me', '2222')
            ->assertSee('A Meta não devolveu os dados do número');

        Http::assertNothingSent();
    }

    public function test_manual_connection_validates_and_uses_the_existing_organization(): void
    {
        config(['services.whatsapp.manual_connection' => true]);
        $organization = WhatsAppAccount::factory()->disconnected()->for($this->organization)->create()->organization;

        Http::fake([
            'graph.facebook.com/v23.0/3333*' => Http::response(['display_phone_number' => '+1 555-078-3881', 'verified_name' => 'Test Number']),
            'graph.facebook.com/v23.0/4444/subscribed_apps' => Http::response(['success' => true]),
        ]);

        Livewire::test('pages::whatsapp.connect')
            ->set('phoneNumberId', 'abc')
            ->call('connectManually')
            ->assertHasErrors(['phoneNumberId', 'businessAccountId', 'accessToken'])
            ->set('phoneNumberId', '3333')
            ->set('businessAccountId', '4444')
            ->set('accessToken', 'EAAG-manual-token-1234567890')
            ->call('connectManually')
            ->assertHasNoErrors()
            ->assertRedirect(route('whatsapp.conexao'));

        $account = WhatsAppAccount::query()->where('phone_number_id', '3333')->sole();
        $this->assertTrue($account->organization->is($organization));
        $this->assertSame(1, Organization::query()->count());
        Http::assertNotSent(fn (Request $request): bool => str_ends_with($request->url(), '/register'));
    }

    public function test_number_of_another_organization_is_not_shown_nor_reused(): void
    {
        WhatsAppAccount::factory()->create(['display_phone_number' => '+55 11 90000-0000']);

        $this->get(route('whatsapp.conexao'))
            ->assertOk()
            ->assertDontSee('+55 11 90000-0000');

        $organization = app(AccountConnector::class)->organizationForNewConnection(app(BusinessRepository::class));
        $this->assertTrue($organization->is($this->organization));
    }

    public function test_check_marks_the_number_with_error_when_meta_refuses(): void
    {
        WhatsAppAccount::factory()->for($this->organization)->create();
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Session has expired.', 'code' => 190]], 401)]);

        Livewire::test('pages::whatsapp.connect')
            ->call('checkConnection')
            ->assertSee('A Meta recusou o acesso ao número')
            ->assertSee('Verificar de novo');

        $this->assertSame(WhatsAppAccountStatus::Error, WhatsAppAccount::query()->sole()->status);
    }

    public function test_disconnecting_keeps_the_conversations_and_shows_the_connect_screen_again(): void
    {
        $account = WhatsAppAccount::factory()->for($this->organization)->create();
        Http::fake(['graph.facebook.com/*' => Http::response(['success' => true])]);

        Livewire::test('pages::whatsapp.connect')
            ->call('disconnect')
            ->assertRedirect(route('whatsapp.conexao'));

        $this->assertSame(WhatsAppAccountStatus::Disconnected, $account->fresh()->status);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'DELETE'
            && str_ends_with($request->url(), "/{$account->business_account_id}/subscribed_apps"));

        $this->get(route('whatsapp.conexao'))
            ->assertSee('WhatsApp desconectado')
            ->assertSee('Conecte o WhatsApp do seu negócio');
    }

    public function test_access_token_is_never_rendered(): void
    {
        WhatsAppAccount::factory()->for($this->organization)->create(['access_token' => 'EAAG-super-secret']);

        $this->get(route('whatsapp.conexao'))
            ->assertOk()
            ->assertDontSee('EAAG-super-secret');
    }
}
