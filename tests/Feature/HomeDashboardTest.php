<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Support\Dashboard;
use App\Support\Demo\AppointmentRepository;
use App\Support\Demo\ConversationRepository;
use App\Support\Demo\InterviewRepository;
use App\Support\Demo\PaymentRepository;
use App\Support\Demo\QuoteRepository;
use App\Support\Demo\ServiceOrderRepository;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class HomeDashboardTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::create(2026, 12, 12, 10, 0));
        $this->signIn();
    }

    public function test_home_shows_greeting_and_summary_derived_from_demo_data(): void
    {
        $this->get(route('inicio'))
            ->assertOk()
            ->assertSee('<title>Início · ServiceFlow</title>', false)
            ->assertSee('Bom dia, Maycon!')
            ->assertSee('Aqui está o resumo do seu negócio.')
            ->assertSeeInOrder(['3', 'Conversas hoje', '+3 novas'])
            ->assertSeeInOrder(['4', 'Orçamentos em aberto'])
            ->assertSeeInOrder(['3', 'Serviços na agenda hoje'])
            ->assertSeeInOrder(['R$ 1.580,00', 'Entrou este mês'])
            ->assertSee('3 sugestões de resposta para suas conversas')
            ->assertSee('Navegação principal');
    }

    public function test_each_summary_card_leads_to_its_area(): void
    {
        $html = $this->get(route('inicio'))->getContent();

        $cards = [
            'conversas' => 'mensagens.index',
            'orcamentos' => 'orcamentos.index',
            'agenda' => 'agenda.index',
            'entrou' => 'financeiro.index',
            'falta-receber' => 'financeiro.index',
        ];

        foreach ($cards as $card => $routeName) {
            $this->assertMatchesRegularExpression(
                '/<a href="'.preg_quote(route($routeName), '/').'"[^>]*data-card="'.$card.'"/',
                $html,
                "O cartão {$card} deveria levar a {$routeName}."
            );
        }
    }

    public function test_attention_list_shows_what_depends_on_the_provider(): void
    {
        $this->get(route('inicio'))
            ->assertSee('Precisa da sua atenção')
            ->assertSee('Juliana Mendes precisa de você')
            ->assertSee('Tem garantia do serviço?')
            ->assertSee('Novo contato: Patrícia Rocha')
            ->assertSee('Orçamento em rascunho')
            ->assertSee('Carlos Souza · R$ 530,00 · ainda não enviado')
            ->assertSee('Orçamento sem resposta')
            ->assertSee('Juliana Mendes · R$ 710,00 · enviado há 3 dias')
            ->assertSee('O assistente marcou Patrícia Rocha')
            ->assertSee('Notificações: 5 itens precisam da sua atenção');
    }

    public function test_attention_item_can_be_marked_as_seen_and_restored(): void
    {
        Livewire::test('pages::home')
            ->assertSee('Novo contato: Patrícia Rocha')
            ->call('dismiss', 'contato-3')
            ->assertDontSee('Novo contato: Patrícia Rocha')
            ->assertSee('Juliana Mendes precisa de você');

        $this->assertCount(4, app(Dashboard::class)->attentionItems());

        $component = Livewire::test('pages::home');

        foreach (app(Dashboard::class)->attentionItems() as $item) {
            $component->call('dismiss', $item['key']);
        }

        $component->assertSee('Tudo em dia')
            ->assertSee('Mostrar itens vistos')
            ->call('restoreDismissed')
            ->assertSee('Novo contato: Patrícia Rocha')
            ->assertDontSee('Tudo em dia');
    }

    public function test_upcoming_appointments_and_services_in_progress(): void
    {
        $this->get(route('inicio'))
            ->assertSee('Próximos compromissos')
            ->assertSeeInOrder(['08:00', 'Hoje', 'Instalação de ar-condicionado', 'Carlos Souza', 'Rua das Palmeiras, 120'])
            ->assertSeeInOrder(['10:30', 'Limpeza de ar-condicionado', 'Fernanda Lima'])
            ->assertSeeInOrder(['14:00', 'Manutenção preventiva', 'Roberto Alves'])
            ->assertSeeInOrder(['09:00', 'Amanhã', 'Visita para avaliação', 'Patrícia Rocha'])
            ->assertSee('Serviços em andamento')
            ->assertSee('Em andamento');
    }

    public function test_interview_invitation_follows_interview_progress(): void
    {
        $this->get(route('inicio'))
            ->assertSee('Ensine seu negócio ao assistente')
            ->assertSee(route('entrevista'), false);

        $interviews = app(InterviewRepository::class);
        $interviews->save('restrictions', ['services' => ['answer' => 'Instalação', 'summary' => 'Instalação', 'status' => 'confirmed', 'reply' => '', 'origin' => 'voice']]);

        $this->get(route('inicio'))->assertSee('Continue a entrevista');

        $interviews->complete($interviews->state()['answers']);

        $this->get(route('inicio'))
            ->assertDontSee('Ensine seu negócio ao assistente')
            ->assertDontSee('Continue a entrevista');
    }

    public function test_new_account_shows_first_steps(): void
    {
        foreach ([ConversationRepository::class, QuoteRepository::class, AppointmentRepository::class, ServiceOrderRepository::class] as $repositoryClass) {
            $repository = app($repositoryClass);
            $repository->all()->each(fn (array $record) => $repository->delete($record['id']));
        }

        $this->get(route('inicio'))
            ->assertOk()
            ->assertSee('Seu negócio está começando por aqui')
            ->assertSee('Ensinar seu negócio ao assistente')
            ->assertSee('Cadastrar seus serviços e preços')
            ->assertSee('Conectar seu WhatsApp')
            ->assertDontSee('Orçamentos em aberto')
            ->assertDontSee('Precisa da sua atenção');
    }

    public function test_new_account_state_can_be_simulated(): void
    {
        $this->get(route('inicio', ['simular' => 'conta-nova']))
            ->assertOk()
            ->assertSee('Seu negócio está começando por aqui')
            ->assertDontSee('Entrou este mês')
            ->assertDontSee('Falta receber');
    }

    public function test_greeting_changes_with_time_of_day(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 12, 15, 0));
        $this->get(route('inicio'))->assertSee('Boa tarde, Maycon!');

        Carbon::setTestNow(Carbon::create(2026, 12, 12, 20, 0));
        $this->get(route('inicio'))->assertSee('Boa noite, Maycon!');
    }

    public function test_money_received_this_month_comes_from_payments_even_on_the_first_day(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 10, 0));

        $this->get(route('inicio'))->assertSeeInOrder(['R$ 1.580,00', 'Entrou este mês']);

        app(PaymentRepository::class)->register(['id' => 99, 'client_name' => 'Paulo Teste'], 100, PaymentMethod::Pix, now());

        $this->get(route('inicio'))->assertSeeInOrder(['R$ 1.680,00', 'Entrou este mês']);
    }

    public function test_outstanding_card_shows_what_clients_still_owe(): void
    {
        $this->get(route('inicio'))
            ->assertSeeInOrder(['Falta receber', 'R$ 870,00', 'Serviços já feitos que o cliente ainda não pagou.']);
    }

    public function test_outstanding_card_disappears_when_everything_is_paid(): void
    {
        $payments = app(PaymentRepository::class);
        $orders = app(ServiceOrderRepository::class);
        $payments->register($orders->findOrFail(6), 720, PaymentMethod::Pix, now());
        $payments->register($orders->findOrFail(7), 150, PaymentMethod::Cash, now());

        $this->get(route('inicio'))
            ->assertOk()
            ->assertDontSeeHtml('data-card="falta-receber"');
    }
}
