<?php

namespace Tests\Feature;

use App\Support\ClientOverview;
use App\Support\Demo\AppointmentRepository;
use App\Support\Demo\ClientRepository;
use App\Support\Demo\QuoteRepository;
use App\Support\Demo\ServiceOrderRepository;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\TestCase;

class ServiceOrdersTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Segunda-feira, com a instalação do Carlos em andamento.
        Carbon::setTestNow('2026-12-14 09:00:00');
        $this->signIn();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_list_shows_open_orders_first_then_finished_ones(): void
    {
        $response = $this->get(route('ordens-de-servico.index'))
            ->assertOk()
            ->assertSee('<title>Ordens de serviço · ServiceFlow</title>', false)
            ->assertSee('3 serviços em aberto')
            ->assertSee(route('ordens-de-servico.show', 1), false)
            ->assertDontSee('em construção');

        $this->assertInOrder($response->getContent(), [
            'data-ordem="1"', 'data-ordem="2"', 'data-ordem="3"', 'data-ordem="7"', 'data-ordem="4"', 'data-ordem="6"', 'data-ordem="5"',
        ]);
    }

    public function test_list_filters_by_status_and_searches(): void
    {
        $this->assertSame(
            ['todas' => 7, 'aguardando' => 0, 'agendadas' => 2, 'andamento' => 1, 'concluidas' => 4, 'canceladas' => 0],
            app(ServiceOrderRepository::class)->filterCounts(),
        );

        Livewire::test('pages::service-orders.index')
            ->call('setFilter', 'agendadas')
            ->assertSet('filter', 'agendadas')
            ->assertSee('Fernanda Lima')
            ->assertSee('Roberto Alves')
            ->assertDontSee('data-ordem="1"', false)
            ->call('setFilter', 'invalido')
            ->assertSet('filter', 'todas')
            ->set('search', 'palmeiras')
            ->assertSee('data-ordem="1"', false)
            ->assertDontSee('data-ordem="2"', false)
            ->set('search', 'geladeira')
            ->assertSee('Nenhuma ordem encontrada')
            ->call('clearSearch')
            ->assertSet('search', '')
            ->assertSee('data-ordem="5"', false);
    }

    public function test_empty_list_can_be_simulated(): void
    {
        $this->get(route('ordens-de-servico.index', ['simular' => 'vazio']))
            ->assertOk()
            ->assertSee('Nenhuma ordem de serviço ainda')
            ->assertSee(route('orcamentos.index'), false);
    }

    public function test_order_without_date_is_listed_and_can_be_scheduled_from_the_detail(): void
    {
        $order = $this->orderFromQuote(1);

        $this->assertSame([['name' => 'Suporte metálico', 'quantity' => 1]], $order['materials']);
        $this->assertSame('Aguardando execução', $order['status']);

        Livewire::test('pages::service-orders.index')
            ->call('setFilter', 'aguardando')
            ->assertSee('data-ordem="'.$order['id'].'"', false)
            ->assertSee('Sem data');

        Livewire::test('pages::service-orders.show', ['serviceOrder' => $order['id']])
            ->assertSee('Sem data ainda')
            ->assertSee('Suporte metálico')
            ->assertSee('Orçamento #1')
            ->assertSee(route('agenda.create', ['ordem' => $order['id']]), false)
            ->assertSee('Começar agora');
    }

    public function test_detail_shows_client_service_date_address_materials_responsible_and_evidence(): void
    {
        $this->get(route('ordens-de-servico.show', 1))
            ->assertOk()
            ->assertSee('<title>Ordem de serviço #1 · ServiceFlow</title>', false)
            ->assertSee('Em andamento')
            ->assertSee('Carlos Souza')
            ->assertSee('Instalação de ar-condicionado')
            ->assertSee('14/12/2026 às 08:00')
            ->assertSee('Rua das Palmeiras, 120')
            ->assertSee('Maycon Oliveira (você)')
            ->assertSee('Tubulação de cobre (metro)')
            ->assertSee('Evidências do serviço')
            ->assertSee('Condensadora instalada')
            ->assertSee('Concluir serviço')
            ->assertSee(route('agenda.show', 1), false)
            ->assertSee(route('clientes.show', 1), false);

        $this->get(route('ordens-de-servico.show', 99))->assertNotFound();
    }

    public function test_status_flow_from_scheduled_to_completed(): void
    {
        Livewire::test('pages::service-orders.show', ['serviceOrder' => 2])
            ->assertSee('Começar serviço')
            ->assertDontSee('data-acao="concluir"', false)
            ->call('start')
            ->assertSee('Serviço iniciado.')
            ->assertSee('data-acao="concluir"', false)
            ->set('completionNotes', 'Dreno desentupido. Recomendei limpeza a cada 6 meses.')
            ->call('complete')
            ->assertHasNoErrors()
            ->assertSee('Serviço concluído. Ficou registrado no histórico do cliente.')
            ->assertSee('Ver histórico do cliente')
            ->assertSee('Dreno desentupido.');

        $order = app(ServiceOrderRepository::class)->find(2);
        $this->assertSame('Concluído', $order['status']);
        $this->assertSame('2026-12-14 09:00', $order['completed_at']->format('Y-m-d H:i'));
        $this->assertSame(['Ordem criada', 'Serviço agendado', 'Serviço iniciado', 'Serviço concluído'], collect($order['history'])->pluck('title')->all());

        // O compromisso de hoje ligado à ordem também fica feito.
        $this->assertSame('Concluído', app(AppointmentRepository::class)->find(2)['status']);

        // E a conclusão entra no histórico do cliente.
        $event = app(ClientOverview::class)->timeline(app(ClientRepository::class)->find(2))->firstWhere('url', route('ordens-de-servico.show', 2));
        $this->assertSame('Serviço concluído', $event['title']);
        $this->assertStringContainsString('Dreno desentupido.', $event['description']);
    }

    public function test_completing_cancels_future_appointments_of_the_order(): void
    {
        $order = $this->orderFromQuote(1);
        app(ServiceOrderRepository::class)->schedule($order['id'], now()->addDays(2)->setTime(9, 0));
        $appointment = app(AppointmentRepository::class)->save([
            'client_id' => 1, 'client_name' => 'Carlos Souza', 'service' => $order['service'], 'address' => null,
            'starts_at' => now()->addDays(2)->setTime(9, 0), 'duration_minutes' => 60, 'status' => 'Agendado', 'notes' => null,
            'service_order_id' => $order['id'],
        ]);

        // Agendada para depois de amanhã: ainda não dá para começar.
        $this->assertSame(['cancel'], ServiceOrderRepository::availableActions(app(ServiceOrderRepository::class)->find($order['id'])));

        app(ServiceOrderRepository::class)->unschedule($order['id']);

        Livewire::test('pages::service-orders.show', ['serviceOrder' => $order['id']])
            ->call('start')
            ->call('complete')
            ->assertSee('O compromisso futuro desta ordem foi cancelado');

        $this->assertSame('Cancelado', app(AppointmentRepository::class)->find($appointment['id'])['status']);
    }

    public function test_order_can_be_cancelled_with_reason_and_reopened(): void
    {
        Livewire::test('pages::service-orders.show', ['serviceOrder' => 3])
            ->set('cancelReason', 'Cliente vendeu o aparelho.')
            ->call('cancel')
            ->assertSee('Ordem de serviço cancelada. O horário na agenda ficou livre.')
            ->assertSee('Cliente vendeu o aparelho.')
            ->assertSee('Reabrir ordem')
            ->assertDontSee('Adicionar foto')
            ->call('reopen')
            ->assertSee('Ordem reaberta.')
            ->assertSee('Agendar serviço');

        $this->assertSame('Cancelado', app(AppointmentRepository::class)->find(3)['status']);

        $order = app(ServiceOrderRepository::class)->find(3);
        $this->assertSame('Aguardando execução', $order['status']);
        $this->assertNull($order['scheduled_at']);
        $this->assertNull($order['cancel_reason']);
    }

    public function test_invalid_transitions_are_refused(): void
    {
        $orders = app(ServiceOrderRepository::class);

        $this->assertSame([], ServiceOrderRepository::availableActions($orders->find(4)));
        $this->assertSame(['complete', 'cancel'], ServiceOrderRepository::availableActions($orders->find(1)));

        Livewire::test('pages::service-orders.show', ['serviceOrder' => 4])
            ->assertSee('Concluído em')
            ->call('start')
            ->call('cancel')
            ->assertSet('notice', null);

        $this->assertSame('Concluído', $orders->find(4)['status']);

        $this->expectException(InvalidArgumentException::class);
        $orders->complete(3);
    }

    public function test_photos_and_notes_are_kept_during_the_session(): void
    {
        Storage::fake('local');

        Livewire::test('pages::service-orders.show', ['serviceOrder' => 1])
            ->set('photoUploads', [UploadedFile::fake()->image('IMG_2041.jpg')])
            ->assertSee('Foto adicionada.')
            ->assertSee('IMG_2041')
            ->assertSee('3 fotos')
            ->call('removePhoto', 1)
            ->assertDontSee('Condensadora instalada')
            ->set('notes', str_repeat('a', 1001))
            ->call('saveNotes')
            ->assertHasErrors(['notes' => 'max'])
            ->set('notes', 'Passar a tubulação por dentro da parede.')
            ->call('saveNotes')
            ->assertHasNoErrors()
            ->assertSee('Observações salvas.');

        $order = app(ServiceOrderRepository::class)->find(1);
        $this->assertSame(['Aparelho no quarto', 'IMG_2041'], collect($order['photos'])->pluck('label')->all());
        $this->assertSame('upload', $order['photos'][1]['kind']);
        Storage::disk('local')->assertExists($order['photos'][1]['path']);

        $this->get(route('ordens-de-servico.foto', [1, $order['photos'][1]['id']]))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get(route('ordens-de-servico.foto', [1, 1]))->assertNotFound();
        $this->assertSame('Passar a tubulação por dentro da parede.', $order['notes']);
    }

    public function test_appointment_done_without_finishing_the_service_keeps_the_order_in_progress(): void
    {
        Livewire::test('pages::agenda.show', ['appointment' => 3])
            ->set('completeServiceOrder', false)
            ->call('complete')
            ->assertSee('A ordem de serviço #3 continua em andamento.');

        $this->assertSame('Em andamento', app(ServiceOrderRepository::class)->find(3)['status']);
        $this->assertSame('Concluído', app(AppointmentRepository::class)->find(3)['status']);
    }

    public function test_other_screens_link_to_the_order_detail(): void
    {
        $this->get(route('inicio'))->assertSee(route('ordens-de-servico.show', 1), false);
        $this->get(route('agenda.show', 1))->assertSee(route('ordens-de-servico.show', 1), false);
        $this->get(route('clientes.show', 5))->assertSee(route('ordens-de-servico.show', 4), false);

        $html = $this->get(route('orcamentos.show', 5))->getContent();
        $this->assertMatchesRegularExpression('/href="'.preg_quote(route('ordens-de-servico.show', 4), '/').'"[^>]*data-ver-ordem/', $html);
    }

    /**
     * @return array<string, mixed>
     */
    private function orderFromQuote(int $quoteId): array
    {
        $quotes = app(QuoteRepository::class);
        $quote = $quotes->find($quoteId);

        return app(ServiceOrderRepository::class)->createFromQuote($quote, $quotes->total($quote), 'Rua das Palmeiras, 120');
    }

    /**
     * @param  list<string>  $texts
     */
    private function assertInOrder(string $html, array $texts): void
    {
        $position = 0;

        foreach ($texts as $text) {
            $found = mb_strpos($html, $text, $position);
            $this->assertNotFalse($found, 'Texto fora de ordem ou ausente: '.$text);
            $position = $found + mb_strlen($text);
        }
    }

    public function test_new_order_without_quote_is_created_from_the_form(): void
    {
        $component = Livewire::withQueryParams(['cliente' => 1])
            ->test('pages::service-orders.form')
            ->assertSet('clientId', '1')
            ->assertSet('address', 'Rua das Palmeiras, 120 - Jardim Botânico - Campinas - SP')
            ->set('service', 'Troca de capacitor')
            ->assertSet('total', '180,00')
            ->call('addProduct', 1)
            ->call('addProduct', 1)
            ->call('addMaterial', 'Fita isolante')
            ->set('description', 'Aparelho liga e não gela.')
            ->call('save')
            ->assertHasNoErrors();

        $order = app(ServiceOrderRepository::class)->all()->sortByDesc('id')->first();
        $component->assertRedirect(route('ordens-de-servico.show', $order['id']));

        $this->assertSame('Carlos Souza', $order['client_name']);
        $this->assertSame('Troca de capacitor', $order['service']);
        $this->assertSame(180.0, $order['total']);
        $this->assertSame('Aguardando execução', $order['status']);
        $this->assertNull($order['quote_id']);
        $this->assertSame([['name' => 'Suporte metálico', 'quantity' => 2], ['name' => 'Fita isolante', 'quantity' => 1]], $order['materials']);
        $this->assertSame('Ordem criada', $order['history'][0]['title']);

        $this->get(route('ordens-de-servico.show', $order['id']))->assertSee('Ordem de serviço criada.');
    }

    public function test_new_order_form_validates_the_fields(): void
    {
        Livewire::test('pages::service-orders.form')
            ->call('save')
            ->assertHasErrors(['clientId' => 'required', 'service' => 'required'])
            ->call('chooseClient', 2)
            ->set('service', '__outro')
            ->set('total', 'abc')
            ->call('addMaterial')
            ->set('materials.0.quantity', 2)
            ->call('save')
            ->assertHasErrors(['customService' => 'required', 'materials.0.name' => 'required'])
            ->set('customService', 'Troca de controle')
            ->set('materials.0.name', 'Controle remoto')
            ->call('save')
            ->assertHasErrors(['total']);
    }

    public function test_open_order_can_be_changed_and_the_change_goes_to_the_history(): void
    {
        Livewire::test('pages::service-orders.form', ['serviceOrder' => 2])
            ->assertSet('service', 'Limpeza de ar-condicionado')
            ->assertSet('total', '300,00')
            ->set('total', '350,00')
            ->set('address', 'Av. Brasil, 600')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('ordens-de-servico.show', 2));

        $order = app(ServiceOrderRepository::class)->find(2);
        $this->assertSame(350.0, $order['total']);
        $this->assertSame('Av. Brasil, 600', $order['address']);
        $this->assertSame('Agendado', $order['status']);
        $this->assertSame('Ordem alterada', last($order['history'])['title']);
        $this->assertSame('Endereço e valor.', last($order['history'])['description']);

        Livewire::test('pages::service-orders.show', ['serviceOrder' => 2])->assertSee(route('ordens-de-servico.edit', 2), false);
    }

    public function test_finished_order_cannot_be_changed(): void
    {
        Livewire::test('pages::service-orders.form', ['serviceOrder' => 4])
            ->assertRedirect(route('ordens-de-servico.show', 4));

        Livewire::test('pages::service-orders.show', ['serviceOrder' => 4])->assertDontSee(route('ordens-de-servico.edit', 4), false);

        $this->expectException(InvalidArgumentException::class);
        app(ServiceOrderRepository::class)->updateDetails(4, [
            'client_id' => 5, 'client_name' => 'Marcos Silva', 'service' => 'Outro', 'address' => null, 'total' => 1.0, 'description' => null, 'materials' => [],
        ]);
    }

    public function test_photo_upload_rejects_files_that_are_not_images(): void
    {
        Storage::fake('local');

        Livewire::test('pages::service-orders.show', ['serviceOrder' => 1])
            ->set('photoUploads', [UploadedFile::fake()->create('contrato.pdf', 20, 'application/pdf')])
            ->assertHasErrors(['photoUploads.0']);

        $this->assertCount(2, app(ServiceOrderRepository::class)->find(1)['photos']);
    }

    public function test_list_offers_a_new_order(): void
    {
        $this->get(route('ordens-de-servico.index'))->assertSee(route('ordens-de-servico.create'), false);
        $this->get(route('ordens-de-servico.index', ['simular' => 'vazio']))->assertSee('Nova ordem de serviço');
        $this->get(route('clientes.show', 1))->assertSee(route('ordens-de-servico.create', ['cliente' => 1]), false);
    }
}
