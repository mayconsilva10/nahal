<?php

namespace Tests\Feature;

use App\Enums\WhatsAppAccountStatus;
use App\Models\WhatsAppAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WhatsAppConnectAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_connects_the_number_after_validating_it_with_meta(): void
    {
        Http::fake([
            'graph.facebook.com/v23.0/1111*' => Http::response(['display_phone_number' => '+1 555-078-3881', 'verified_name' => 'Test Number']),
            'graph.facebook.com/v23.0/2222/subscribed_apps' => Http::response(['success' => true]),
        ]);

        $this->artisan('whatsapp:connect', ['--organization' => 'Clima Bom', '--phone-number-id' => '1111', '--business-account-id' => '2222'])
            ->expectsQuestion('Token de acesso (não aparece na tela)', 'EAAG-secret')
            ->expectsOutputToContain('+1 555-078-3881')
            ->assertSuccessful();

        $account = WhatsAppAccount::query()->sole();
        $this->assertSame('Clima Bom', $account->organization->name);
        $this->assertSame('EAAG-secret', $account->access_token);
        $this->assertSame(WhatsAppAccountStatus::Connected, $account->status);
        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/2222/subscribed_apps'));
    }

    public function test_invalid_token_does_not_save_the_account(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Invalid OAuth access token.', 'code' => 190]], 401)]);

        $this->artisan('whatsapp:connect', ['--organization' => 'Clima Bom', '--phone-number-id' => '1111', '--business-account-id' => '2222'])
            ->expectsQuestion('Token de acesso (não aparece na tela)', 'bad')
            ->expectsOutputToContain('Invalid OAuth access token.')
            ->assertFailed();

        $this->assertDatabaseCount('whatsapp_accounts', 0);
    }
}
