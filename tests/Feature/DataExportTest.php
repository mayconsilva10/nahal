<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Organization;
use App\Models\Quote;
use App\Models\User;
use App\Models\WhatsAppAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * "Baixar meus dados" (Etapa 21a): arquivo só com os dados da própria organização, sem segredos, e pedido auditado.
 */
class DataExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_settings_shows_the_download_button_for_a_real_account(): void
    {
        $this->signIn(Organization::factory()->create());

        $this->get(route('mais.configuracoes'))
            ->assertOk()
            ->assertSee('data-privacy-action="export"', false)
            ->assertSee(route('meus-dados.baixar'))
            ->assertSee('Baixar meus dados');
    }

    public function test_download_button_is_translated_to_spanish(): void
    {
        $user = $this->signIn(Organization::factory()->create());
        $user->update(['locale' => 'es']);

        $this->get(route('mais.configuracoes'))
            ->assertOk()
            ->assertSee('Descargar mis datos');
    }

    public function test_export_brings_only_the_own_organization_data_without_secrets(): void
    {
        $organization = Organization::factory()->create(['name' => 'Elétrica do Zé']);
        $account = WhatsAppAccount::factory()->create(['organization_id' => $organization->id, 'access_token' => 'segredo-meta']);
        $conversation = Conversation::factory()->create(['whatsapp_account_id' => $account->id]);
        Message::factory()->create(['conversation_id' => $conversation->id, 'body' => 'Minha tomada queimou']);
        Contact::factory()->create(['organization_id' => $organization->id, 'name' => 'Maria Cliente']);

        $other = Organization::factory()->create(['name' => 'Outra Empresa']);
        $otherAccount = WhatsAppAccount::factory()->create(['organization_id' => $other->id]);
        $otherConversation = Conversation::factory()->create(['whatsapp_account_id' => $otherAccount->id]);
        Message::factory()->create(['conversation_id' => $otherConversation->id, 'body' => 'Mensagem de outro negócio']);
        Contact::factory()->create(['organization_id' => $other->id, 'name' => 'João de Outro']);
        Quote::factory()->create(['organization_id' => $other->id]);

        $this->signIn(User::factory()->for($organization)->create(['email' => 'dono@exemplo.com']));

        $response = $this->post(route('meus-dados.baixar'));

        $response->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="serviceflow-'.now()->format('Y-m-d').'.json"')
            ->assertJsonPath('organization.name', 'Elétrica do Zé')
            ->assertJsonPath('users.0.email', 'dono@exemplo.com')
            ->assertJsonCount(0, 'quotes');

        $content = $response->getContent();
        $this->assertStringContainsString('Maria Cliente', $content);
        $this->assertStringContainsString('Minha tomada queimou', $content);
        $this->assertStringNotContainsString('Outra Empresa', $content);
        $this->assertStringNotContainsString('João de Outro', $content);
        $this->assertStringNotContainsString('Mensagem de outro negócio', $content);
        $this->assertStringNotContainsString('segredo-meta', $content);
        $this->assertStringNotContainsString('"password"', $content);
        $this->assertStringNotContainsString('remember_token', $content);
    }

    public function test_export_is_recorded_in_the_audit_log(): void
    {
        $organization = Organization::factory()->create();
        $user = $this->signIn($organization);

        $this->post(route('meus-dados.baixar'))->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $user->id,
            'action' => 'privacy.data_exported',
            'target_type' => $organization->getMorphClass(),
            'target_id' => $organization->id,
        ]);
    }

    public function test_guest_cannot_download(): void
    {
        $this->post(route('meus-dados.baixar'))->assertRedirect(route('entrar'));
        $this->assertDatabaseCount('audit_logs', 0);
    }
}
