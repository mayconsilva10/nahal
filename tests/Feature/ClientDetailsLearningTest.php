<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\WhatsAppAccount;
use App\Support\Ai\ConversationAssistant;
use App\Support\Clients\ClientDetailsRecorder;
use App\Support\Demo\ClientRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class ClientDetailsLearningTest extends TestCase
{
    use RefreshDatabase;

    private WhatsAppAccount $account;

    private Conversation $conversation;

    private Contact $contact;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.gemini.key' => 'test-key', 'services.whatsapp.live_mode' => true]);

        $this->account = WhatsAppAccount::factory()->create();
        $this->conversation = Conversation::factory()->for($this->account, 'whatsappAccount')->create();
        $this->contact = $this->conversation->contact;
        $this->contact->update(['name' => 'Bia', 'wa_id' => '5519991234567']);
        $this->signIn($this->account->organization);
    }

    public function test_assistant_fills_empty_fields_and_keeps_the_client_words(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => $this->gemini($this->details(
            email: ['value' => 'Bia@Email.com', 'evidence' => 'meu e-mail é Bia@Email.com', 'certain' => true],
            address: ['street' => 'Rua das Flores, 10', 'neighborhood' => 'Cambuí', 'city' => 'Campinas - SP', 'evidence' => 'moro na Rua das Flores, 10, no Cambuí', 'certain' => true],
            interest: ['value' => 'Limpeza de split', 'evidence' => 'quero limpar o split', 'certain' => true],
        ))]);

        app(ConversationAssistant::class)->analyze($this->clientSays('Oi, quero limpar o split. Moro na Rua das Flores, 10, no Cambuí'));

        $contact = $this->contact->fresh();
        $this->assertSame('bia@email.com', $contact->email);
        $this->assertSame('Rua das Flores, 10', $contact->address);
        $this->assertSame('Cambuí', $contact->neighborhood);
        $this->assertSame('Campinas - SP', $contact->city);
        $this->assertSame('Limpeza de split', $contact->interest);
        $this->assertSame('moro na Rua das Flores, 10, no Cambuí', $contact->assistant_filled['address']['evidence']);
        $this->assertNull($contact->assistant_suggestions);

        Http::assertSent(function (Request $request): bool {
            $prompt = $request['contents'][0]['parts'][0]['text'];

            return str_contains($prompt, '## Cadastro do cliente') && str_contains($prompt, 'Nome: Bia')
                && str_contains(json_encode($request->data()), 'client_details');
        });

        $this->get(route('clientes.show', $contact->id))
            ->assertOk()
            ->assertSee('Anotado pelo assistente')
            ->assertSee('o cliente disse “moro na Rua das Flores, 10, no Cambuí”', false)
            ->assertDontSee('O assistente descobriu na conversa');
    }

    public function test_different_or_uncertain_data_waits_for_the_provider(): void
    {
        $this->contact->update(['address' => 'Av. Brasil, 560', 'interest' => 'Instalação']);

        Http::fake(['generativelanguage.googleapis.com/*' => $this->gemini($this->details(
            name: ['value' => 'Beatriz Souza', 'evidence' => 'aqui é a Beatriz Souza', 'certain' => true],
            email: ['value' => 'bia@email.com', 'evidence' => 'acho que é bia@email.com', 'certain' => false],
            address: ['street' => 'Rua Conceição, 233', 'neighborhood' => 'Centro', 'city' => '', 'evidence' => 'agora é na loja, Rua Conceição, 233', 'certain' => true],
            interest: ['value' => 'Limpeza de split', 'evidence' => 'quero limpar', 'certain' => true],
            wantsQuote: true,
        ))]);

        app(ConversationAssistant::class)->analyze($this->clientSays('Aqui é a Beatriz Souza, quanto fica a limpeza na loja, Rua Conceição, 233?'));

        $contact = $this->contact->fresh();
        $this->assertSame('Bia', $contact->name);
        $this->assertNull($contact->email);
        $this->assertSame('Av. Brasil, 560', $contact->address);
        $this->assertSame('Instalação', $contact->interest);
        $this->assertSame('Novo contato', $contact->status);
        $this->assertEqualsCanonicalizing(['name', 'email', 'address', 'interest', 'status'], collect($contact->assistant_suggestions)->pluck('type')->all());

        $this->get(route('clientes.show', $contact->id))
            ->assertOk()
            ->assertSee('O assistente descobriu na conversa')
            ->assertSee('Disse que se chama')
            ->assertSee('Beatriz Souza')
            ->assertSee('Informou outro endereço')
            ->assertSee('Rua Conceição, 233 - Centro')
            ->assertSee('Hoje no cadastro: Av. Brasil, 560')
            ->assertSee('Mudar a situação para');
    }

    public function test_provider_accepts_or_dismisses_each_suggestion(): void
    {
        $this->contact->update(['address' => 'Av. Brasil, 560']);
        $recorder = app(ClientDetailsRecorder::class);
        $recorder->record($this->contact, $this->details(
            name: ['value' => 'Beatriz Souza', 'evidence' => 'aqui é a Beatriz Souza', 'certain' => true],
            address: ['street' => 'Rua Conceição, 233', 'neighborhood' => 'Centro', 'city' => 'Campinas - SP', 'evidence' => 'na loja, Rua Conceição, 233', 'certain' => true],
            wantsQuote: true,
        ));
        $suggestions = collect($this->contact->fresh()->assistant_suggestions)->keyBy('type');

        Livewire::test('pages::clients.show', ['client' => $this->contact->id])
            ->call('acceptSuggestion', $suggestions['address']['id'], 'other')
            ->assertSee('Endereço guardado em "Outros endereços".')
            ->call('acceptSuggestion', $suggestions['status']['id'])
            ->call('dismissSuggestion', $suggestions['name']['id'])
            ->assertDontSee('O assistente descobriu na conversa');

        $contact = $this->contact->fresh();
        $this->assertSame('Av. Brasil, 560', $contact->address);
        $this->assertSame([['label' => '', 'address' => 'Rua Conceição, 233', 'neighborhood' => 'Centro', 'city' => 'Campinas - SP']], $contact->other_addresses);
        $this->assertSame('Em negociação', $contact->status);
        $this->assertSame('Bia', $contact->name);

        // Descartada não volta com o mesmo valor; o endereço guardado também não vira sugestão de novo.
        $recorder->record($contact, $this->details(
            name: ['value' => 'Beatriz Souza', 'evidence' => 'Beatriz Souza', 'certain' => true],
            address: ['street' => 'Rua Conceição 233', 'neighborhood' => '', 'city' => '', 'evidence' => 'loja', 'certain' => true],
        ));
        $this->assertSame([], ClientRepository::pendingSuggestions(['assistant_suggestions' => $contact->fresh()->assistant_suggestions ?? []]));
    }

    public function test_replacing_the_main_address_and_manual_edits_update_the_marks(): void
    {
        $this->contact->update(['address' => 'Av. Brasil, 560', 'neighborhood' => 'Guanabara']);
        app(ClientDetailsRecorder::class)->record($this->contact, $this->details(
            address: ['street' => 'Rua Nova, 5', 'neighborhood' => 'Centro', 'city' => '', 'evidence' => 'mudei para a Rua Nova, 5', 'certain' => true],
        ));
        $suggestion = $this->contact->fresh()->assistant_suggestions[0];

        Livewire::test('pages::clients.show', ['client' => $this->contact->id])
            ->call('acceptSuggestion', $suggestion['id'])
            ->assertSee('Endereço principal trocado.')
            ->assertSee('Anotado pelo assistente');

        $contact = $this->contact->fresh();
        $this->assertSame(['Rua Nova, 5', 'Centro', null], [$contact->address, $contact->neighborhood, $contact->city]);

        Livewire::test('pages::clients.form', ['client' => $contact->id])
            ->set('address', 'Rua Nova, 50')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertArrayNotHasKey('address', $contact->fresh()->assistant_filled);
        $this->assertArrayHasKey('neighborhood', $contact->fresh()->assistant_filled);
    }

    public function test_new_contact_is_saved_with_the_name_they_said_only_after_the_provider_taps(): void
    {
        $this->contact->update(['name' => null, 'profile_name' => 'Bia 🌸']);
        app(ClientDetailsRecorder::class)->record($this->contact, $this->details(
            name: ['value' => 'Beatriz Souza', 'evidence' => 'sou a Beatriz Souza', 'certain' => true],
        ));
        Message::factory()->for($this->conversation)->create(['body' => 'sou a Beatriz Souza', 'sent_at' => now()->subMinute()]);

        $this->assertNull($this->contact->fresh()->name);
        $this->get(route('clientes.index'))->assertDontSee('Beatriz Souza');

        Livewire::test('pages::messages', ['conversation' => $this->conversation->id])
            ->assertSee('Na conversa, disse que se chama')
            ->assertSee('Salvar como Beatriz Souza')
            ->call('confirmContact');

        $contact = $this->contact->fresh();
        $this->assertSame('Beatriz Souza', $contact->name);
        $this->assertNull($contact->assistant_suggestions);
    }

    /**
     * @param  array<string, mixed>|null  $name
     * @param  array<string, mixed>|null  $email
     * @param  array<string, mixed>|null  $interest
     * @param  array<string, mixed>|null  $address
     * @return array<string, mixed>
     */
    private function details(?array $name = null, ?array $email = null, ?array $interest = null, ?array $address = null, bool $wantsQuote = false): array
    {
        $empty = ['value' => '', 'evidence' => '', 'certain' => false];

        return [
            'name' => $name ?? $empty,
            'email' => $email ?? $empty,
            'interest' => $interest ?? $empty,
            'address' => $address ?? ['street' => '', 'neighborhood' => '', 'city' => '', 'evidence' => '', 'certain' => false],
            'wants_quote' => ['value' => $wantsQuote, 'evidence' => $wantsQuote ? 'quanto fica?' : ''],
        ];
    }

    /**
     * @param  array<string, mixed>  $clientDetails
     */
    private function gemini(array $clientDetails): mixed
    {
        return Http::response([
            'candidates' => [[
                'content' => ['role' => 'model', 'parts' => [['text' => json_encode([
                    'action' => 'reply',
                    'reply' => 'Oi! Já anotei.',
                    'reason' => 'Resposta simples.',
                    'client_details' => $clientDetails,
                ])]]],
                'finishReason' => 'STOP',
            ]],
        ]);
    }

    private function clientSays(string $body): Message
    {
        return Message::factory()->for($this->conversation)->create(['body' => $body, 'sent_at' => now()->subMinute()]);
    }
}
