<?php

namespace Tests\Feature;

use App\Support\Demo\ConversationRepository;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class TriageMessagesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::create(2026, 12, 12, 10, 0));
    }

    public function test_inbox_marks_conversations_with_a_triage_and_filters_the_ready_ones(): void
    {
        $component = Livewire::test('pages::messages')
            ->assertSee('Pronto para você')
            ->assertSee('Coletando dados')
            ->assertSeeInOrder(['Novos', '1', 'Fichas prontas', '1']);

        $component->call('setFilter', 'fichas')
            ->assertSee('Carlos Souza')
            ->assertDontSee('Patrícia Rocha')
            ->assertDontSee('Fernanda Lima');
    }

    public function test_conversation_shows_the_triage_with_answers_and_what_is_missing(): void
    {
        Livewire::test('pages::messages', ['conversation' => 3])
            ->assertSee('Ficha · Instalação de ar-condicionado')
            ->assertSee('Coletando dados')
            ->assertSee('Cambuí, Campinas')
            ->assertSee('Ainda não respondeu')
            ->assertSee('Faltam 3 respostas')
            ->assertSee('Só você decide. O assistente nunca diz ao cliente se ele vai ser atendido.');

        Livewire::test('pages::messages', ['conversation' => 4])
            ->assertDontSee('Ficha ·');
    }

    public function test_accepting_saves_the_contact_and_can_be_undone(): void
    {
        Livewire::test('pages::messages', ['conversation' => 1])
            ->call('acceptTriage')
            ->assertSee('Pronto! Carlos Souza está nos seus clientes.')
            ->assertSee('Você vai atender')
            ->assertDontSee('Faltam')
            ->call('undoTriageDecision')
            ->assertSee('Vou atender');

        $this->assertNull(app(ConversationRepository::class)->find(1)['triage']['decision']);
    }

    public function test_accepting_a_new_contact_uses_the_name_from_the_triage(): void
    {
        $repository = app(ConversationRepository::class);
        $triage = $repository->find(3)['triage'];
        $triage['answers']['nome'] = ['value' => 'Patrícia Rocha Lima', 'valid' => true];
        $repository->save(['id' => 3, 'triage' => $triage]);

        Livewire::test('pages::messages', ['conversation' => 3])->call('acceptTriage');

        $conversation = $repository->find(3);
        $this->assertFalse($conversation['is_new_contact']);
        $this->assertSame('Patrícia Rocha Lima', $conversation['contact_name']);
    }

    public function test_declining_leaves_a_polite_reply_to_review_without_sending(): void
    {
        $messagesBefore = count(app(ConversationRepository::class)->find(1)['messages']);

        Livewire::test('pages::messages', ['conversation' => 1])
            ->call('declineTriage')
            ->assertSet('draft', fn (string $draft): bool => str_starts_with($draft, 'Olá, Carlos!') && str_contains($draft, 'não vamos conseguir te atender'))
            ->assertSee('Deixamos uma resposta educada pronta. Confira e envie se quiser.')
            ->assertSee('Você não vai atender');

        $this->assertCount($messagesBefore, app(ConversationRepository::class)->find(1)['messages']);
    }
}
