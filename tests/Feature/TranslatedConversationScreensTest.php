<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Conversation;
use App\Models\ConversationTriage;
use App\Models\Message;
use App\Models\Organization;
use App\Models\TriageScript;
use App\Models\User;
use App\Models\WhatsAppAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Mensagens, clientes, ficha de triagem e conexão do WhatsApp em espanhol: sem nenhum texto em português.
 */
class TranslatedConversationScreensTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.whatsapp.live_mode' => true]);
        $this->organization = Organization::factory()->inCountry('MX')->create(['activity' => 'Electricista']);
        $this->signIn(User::factory()->for($this->organization)->create(['locale' => 'es']));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function emptyScreens(): array
    {
        return [
            'mensagens' => ['mensagens.index', 'Todavía no hay conversaciones'],
            'clientes' => ['clientes.index', 'Todavía no hay clientes'],
            'novo cliente' => ['clientes.create', 'Solo el nombre y el WhatsApp son obligatorios'],
            'fichas' => ['triagem.index', 'Lo que el asistente pregunta antes de pasarte el cliente'],
            'nova ficha' => ['triagem.create', '¿Cómo quieres empezar?'],
            'conectar whatsapp' => ['whatsapp.conexao', 'Conecta el WhatsApp de tu negocio'],
        ];
    }

    #[DataProvider('emptyScreens')]
    public function test_screen_in_spanish_has_no_portuguese_text(string $route, string $spanishPhrase): void
    {
        $response = $this->get(route($route), ['Accept-Language' => 'pt-BR'])->assertOk();

        $response->assertSee($spanishPhrase);
        $this->assertNoPortuguese($response);
    }

    public function test_new_triage_screen_offers_the_templates_in_spanish_with_the_matching_one_first(): void
    {
        $this->get(route('triagem.create'))
            ->assertSeeInOrder(['Servicio eléctrico', 'Para ti', 'Instalación de aire acondicionado'])
            ->assertSee('Demanda laboral');
    }

    public function test_client_details_and_list_in_spanish_translate_status_and_history(): void
    {
        $client = Contact::factory()->for($this->organization)->create([
            'name' => 'Juana Pérez',
            'wa_id' => '5215512345678',
            'interest' => null,
            'status' => 'Cliente ativo',
        ]);

        $details = $this->get(route('clientes.show', $client))->assertOk();
        $details->assertSee('Cliente activo')->assertSee('Historial')->assertSee('Cliente registrado')->assertSee('Todavía no hay direcciones.');
        $this->assertNoPortuguese($details);

        $list = $this->get(route('clientes.index'))->assertOk();
        $list->assertSee('Cliente activo')->assertSee('Último contacto');
        $this->assertNoPortuguese($list);
    }

    public function test_conversation_in_spanish_shows_triage_and_human_attention_without_portuguese(): void
    {
        $account = WhatsAppAccount::factory()->for($this->organization)->create();
        $contact = Contact::factory()->for($this->organization)->create(['name' => null, 'profile_name' => 'Marta']);
        $conversation = Conversation::factory()->for($account, 'whatsappAccount')->for($contact)->create([
            'organization_id' => $this->organization->id,
            'needs_human' => true,
            'human_reason' => null,
        ]);
        Message::factory()->for($conversation)->create(['body' => 'Hola, ¿cuánto cuesta?', 'sent_at' => now()->subMinutes(5)]);

        app()->setLocale('es');
        ConversationTriage::factory()->for($conversation)->create();
        app()->setLocale('pt_BR');

        $inbox = $this->get(route('mensagens.index'))->assertOk();
        $inbox->assertSee('WhatsApp conectado')->assertSee('Contacto nuevo')->assertSee('Recogiendo datos');
        $this->assertNoPortuguese($inbox);

        $chat = $this->get(route('mensagens.show', $conversation))->assertOk();
        $chat->assertSee('Necesita atención de una persona')
            ->assertSee('Demanda laboral')
            ->assertSee('Todavía no respondió')
            ->assertSee('Lo voy a atender')
            ->assertSee('Escribe un mensaje');
        $this->assertNoPortuguese($chat);
    }

    public function test_declining_in_spanish_leaves_a_spanish_reply_to_review(): void
    {
        $account = WhatsAppAccount::factory()->for($this->organization)->create();
        $contact = Contact::factory()->for($this->organization)->create(['name' => 'Marta Gómez']);
        $conversation = Conversation::factory()->for($account, 'whatsappAccount')->for($contact)->create(['organization_id' => $this->organization->id]);
        Message::factory()->for($conversation)->create(['body' => 'Hola', 'sent_at' => now()->subMinutes(5)]);
        ConversationTriage::factory()->for($conversation)->ready()->create();

        app()->setLocale('es');

        Livewire::test('pages::messages', ['conversation' => $conversation->id])
            ->call('declineTriage')
            ->assertSet('draft', fn (string $draft): bool => str_starts_with($draft, '¡Hola, Marta!') && str_contains($draft, 'no vamos a poder atenderte'))
            ->assertSee('Dejamos lista una respuesta amable. Revísala y envíala si quieres.')
            ->assertSee('No lo vas a atender');
    }

    public function test_connected_whatsapp_screen_in_spanish_has_no_portuguese_text(): void
    {
        WhatsAppAccount::factory()->for($this->organization)->create(['verified_name' => 'Taller Juárez']);

        $response = $this->get(route('whatsapp.conexao'))->assertOk();

        $response->assertSee('Conectado')->assertSee('Revisar conexión')->assertSee('Bueno saber');
        $this->assertNoPortuguese($response);
    }

    public function test_triage_template_and_notices_follow_the_spanish_interface(): void
    {
        app()->setLocale('es');

        Livewire::test('pages::triage.form')
            ->call('useTemplate', 'eletricista')
            ->assertSet('name', 'Servicio eléctrico')
            ->assertSet('fields.0.label', 'Nombre')
            ->call('save')
            ->assertRedirect(route('triagem.index'));

        $script = TriageScript::query()->where('organization_id', $this->organization->id)->sole();
        $this->assertSame('Servicio eléctrico', $script->name);

        Livewire::test('pages::triage.index')
            ->call('toggle', $script->id)
            ->assertSee('El asistente dejó de usar la ficha “Servicio eléctrico”.');
    }
}
