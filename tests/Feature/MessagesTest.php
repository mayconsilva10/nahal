<?php

namespace Tests\Feature;

use App\Support\Dashboard;
use App\Support\Demo\ConversationRepository;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class MessagesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::create(2026, 12, 12, 10, 0));
        $this->signIn();
    }

    public function test_inbox_lists_conversations_with_unread_counts_and_markers(): void
    {
        $this->get(route('mensagens.index'))
            ->assertOk()
            ->assertSee('<title>Mensagens · ServiceFlow</title>', false)
            ->assertSeeInOrder(['Carlos Souza', 'Fernanda Lima', 'Patrícia Rocha', 'Roberto Alves', 'Juliana Mendes', 'Marcos Silva'])
            ->assertSee('Vocês fazem a instalação ainda esta semana?')
            ->assertSee('09:24')
            ->assertSee('Ontem')
            ->assertSee('Novo contato')
            ->assertSee('Precisa de você')
            ->assertSee('Sugestão pronta')
            ->assertSee('Escolha uma conversa')
            ->assertSee(route('mensagens.show', 1), false);
    }

    public function test_filters_show_counts_and_narrow_the_list(): void
    {
        $component = Livewire::test('pages::messages')
            ->assertSet('filter', 'todas')
            ->assertSeeInOrder(['Todas', '6', 'Clientes', '2', 'Orçamentos', '3', 'Novos', '1']);

        $component->call('setFilter', 'novos')
            ->assertSee('Patrícia Rocha')
            ->assertDontSee('Carlos Souza');

        $component->call('setFilter', 'orcamentos')
            ->assertSee('Carlos Souza')
            ->assertSee('Juliana Mendes')
            ->assertDontSee('Roberto Alves');

        $component->call('setFilter', 'invalido')->assertSet('filter', 'todas');
    }

    public function test_search_matches_name_phone_and_message_text(): void
    {
        Livewire::test('pages::messages')
            ->set('search', 'garantia')
            ->assertSee('Juliana Mendes')
            ->assertDontSee('Carlos Souza')
            ->set('search', '99621')
            ->assertSee('Roberto Alves')
            ->assertDontSee('Juliana Mendes')
            ->set('search', 'fernanda')
            ->assertSee('Fernanda Lima')
            ->set('search', 'geladeira')
            ->assertSee('Nenhuma conversa encontrada')
            ->call('clearSearch')
            ->assertSet('search', '')
            ->assertSee('Marcos Silva');
    }

    public function test_opening_a_conversation_shows_history_and_marks_it_as_read(): void
    {
        $this->assertSame(4, app(ConversationRepository::class)->unreadTotal());

        $this->get(route('mensagens.show', 1))
            ->assertOk()
            ->assertSee('Hoje')
            ->assertSeeInOrder([
                'Bom dia! Vocês fazem a instalação de ar-condicionado split',
                'A instalação começa em R$ 450,00',
                'Enviada pelo assistente',
                'Precisaria do suporte também.',
            ])
            ->assertSee('Voltar para as conversas');

        $this->assertSame(3, app(ConversationRepository::class)->unreadTotal());
    }

    public function test_unknown_conversation_returns_not_found(): void
    {
        $this->get(route('mensagens.show', 999))->assertNotFound();
    }

    public function test_sending_a_message_updates_the_history(): void
    {
        Livewire::test('pages::messages', ['conversation' => 4])
            ->call('send')
            ->assertHasErrors(['draft' => 'required'])
            ->assertSee('Escreva a mensagem antes de enviar.')
            ->set('draft', 'Posso sim, Roberto. Sexta às 9h fica bom?')
            ->call('send')
            ->assertHasNoErrors()
            ->assertSet('draft', '')
            ->assertSee('Posso sim, Roberto. Sexta às 9h fica bom?')
            ->assertDispatched('message-sent');

        $conversation = app(ConversationRepository::class)->find(4);
        $last = app(ConversationRepository::class)->lastMessage($conversation);

        $this->assertSame('business', $last['from']);
        $this->assertSame('Posso sim, Roberto. Sexta às 9h fica bom?', $last['body']);
        $this->assertFalse($last['via_assistant']);
    }

    public function test_assistant_suggestion_is_never_sent_without_the_provider(): void
    {
        $repository = app(ConversationRepository::class);
        $messagesBefore = count($repository->find(1)['messages']);

        Livewire::test('pages::messages', ['conversation' => 1])
            ->assertSee('Sugestão do assistente')
            ->assertSee('Vou conferir a agenda desta semana')
            ->assertSee('O horário não foi confirmado');

        $this->assertCount($messagesBefore, $repository->find(1)['messages'], 'Abrir a conversa não pode enviar a sugestão.');

        Livewire::test('pages::messages', ['conversation' => 1])
            ->call('sendSuggestion')
            ->assertDontSee('Enviar sugestão')
            ->assertSee('Sugestão do assistente ·', false);

        $last = $repository->lastMessage($repository->find(1));
        $this->assertCount($messagesBefore + 1, $repository->find(1)['messages']);
        $this->assertTrue($last['via_assistant']);
        $this->assertStringContainsString('Posso montar o orçamento?', $last['body']);
        $this->assertNull($repository->pendingSuggestion($repository->find(1)));
    }

    public function test_suggestion_can_be_edited_before_sending(): void
    {
        Livewire::test('pages::messages', ['conversation' => 2])
            ->call('editSuggestion')
            ->assertSet('editingSuggestion', true)
            ->assertSet('draft', fn (string $draft): bool => str_starts_with($draft, 'Oi, Fernanda!'))
            ->assertSee('Editando a sugestão do assistente')
            ->assertDontSee('Enviar sugestão')
            ->assertDispatched('focus-composer')
            ->set('draft', 'Oi, Fernanda! Passo aí amanhã para avaliar os dois aparelhos.')
            ->call('send')
            ->assertSee('Passo aí amanhã para avaliar os dois aparelhos.')
            ->assertSet('editingSuggestion', false);

        $repository = app(ConversationRepository::class);
        $this->assertTrue($repository->lastMessage($repository->find(2))['via_assistant']);
    }

    public function test_discarding_a_suggestion_updates_the_home_summary(): void
    {
        $this->assertCount(3, app(Dashboard::class)->assistantSuggestions());

        Livewire::test('pages::messages', ['conversation' => 3])
            ->call('dismissSuggestion')
            ->assertDontSee('Enviar sugestão')
            ->assertSee('Sugestão descartada.');

        $this->assertCount(2, app(Dashboard::class)->assistantSuggestions());
        $this->assertCount(1, app(ConversationRepository::class)->find(3)['messages']);
    }

    public function test_conversation_that_needs_a_person_shows_alert_without_suggestion(): void
    {
        Livewire::test('pages::messages', ['conversation' => 5])
            ->assertSee('Precisa de atendimento humano')
            ->assertSee('A garantia do serviço ainda não foi informada.')
            ->assertDontSee('Enviar sugestão')
            ->set('draft', 'Oi, Juliana! A garantia é de 90 dias para a instalação.')
            ->call('send')
            ->assertDontSee('Precisa de atendimento humano');

        $titles = array_column(app(Dashboard::class)->attentionItems(), 'title');
        $this->assertNotContains('Juliana Mendes precisa de você', $titles);
    }

    public function test_human_attention_can_be_resolved_without_replying(): void
    {
        Livewire::test('pages::messages', ['conversation' => 5])
            ->call('resolveHumanAttention')
            ->assertDontSee('Precisa de atendimento humano')
            ->assertSee('A conversa saiu da lista de atenção.');

        $this->assertFalse(app(ConversationRepository::class)->find(5)['needs_human']);
    }

    public function test_new_contact_can_be_saved_as_client(): void
    {
        Livewire::test('pages::messages', ['conversation' => 3])
            ->assertSee('ainda não está nos seus clientes')
            ->call('confirmContact')
            ->assertDontSee('ainda não está nos seus clientes')
            ->assertSee('Contato salvo nos seus clientes.');

        $this->assertFalse(app(ConversationRepository::class)->find(3)['is_new_contact']);
    }

    public function test_conversation_has_shortcuts_to_client_and_new_quote(): void
    {
        $html = $this->get(route('mensagens.show', 1))->getContent();

        $this->assertMatchesRegularExpression('/href="'.preg_quote(route('clientes.show', 1), '/').'"[^>]*data-atalho="cliente"/', $html);
        $this->assertMatchesRegularExpression('/href="'.preg_quote(e(route('orcamentos.create', ['cliente' => 1, 'conversa' => 1])), '/').'"[^>]*data-atalho="orcamento"/', $html);
    }

    public function test_send_failure_can_be_retried(): void
    {
        $component = Livewire::withQueryParams(['simular' => 'falha-envio'])
            ->test('pages::messages', ['conversation' => 6])
            ->set('draft', 'Marcos, tudo certo com o aparelho?')
            ->call('send')
            ->assertSee('Não enviada')
            ->assertSee('Tentar de novo');

        $repository = app(ConversationRepository::class);
        $index = array_key_last($repository->find(6)['messages']);
        $this->assertTrue($repository->find(6)['messages'][$index]['failed']);

        $component->call('retry', $index)->assertDontSee('Não enviada');
        $this->assertFalse($repository->find(6)['messages'][$index]['failed']);
    }

    public function test_empty_inbox_explains_what_happens(): void
    {
        $this->get(route('mensagens.index', ['simular' => 'vazio']))
            ->assertOk()
            ->assertSee('Nenhuma conversa ainda')
            ->assertSee('Conectar seu WhatsApp')
            ->assertSee(route('whatsapp.conexao'));
    }

    public function test_home_links_lead_to_the_conversation(): void
    {
        $html = $this->get(route('inicio'))->getContent();

        $this->assertStringContainsString(route('mensagens.show', 5), $html, 'Juliana precisa de você deve abrir a conversa.');
        $this->assertStringContainsString(route('mensagens.show', 3), $html, 'Novo contato deve abrir a conversa.');
        $this->assertMatchesRegularExpression('/<a href="'.preg_quote(route('mensagens.show', 1), '/').'"[^>]*data-card="assistente"/', $html);
    }
}
