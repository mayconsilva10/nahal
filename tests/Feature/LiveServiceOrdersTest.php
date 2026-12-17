<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Organization;
use App\Models\Product;
use App\Models\ServiceOrder;
use App\Models\WhatsAppAccount;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class LiveServiceOrdersTest extends TestCase
{
    use RefreshDatabase;

    private WhatsAppAccount $account;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-14 09:00:00');
        config(['services.whatsapp.live_mode' => true]);
        $this->account = WhatsAppAccount::factory()->create();
        $this->organization = $this->account->organization;
        $this->signIn($this->organization);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_list_shows_only_the_orders_of_the_organization(): void
    {
        $contact = Contact::factory()->for($this->organization)->create(['name' => 'Bruna Prado']);
        ServiceOrder::factory()->for($this->organization)->for($contact)->create(['service' => 'Limpeza de split']);
        ServiceOrder::factory()->create(['client_name' => 'Cliente de outra empresa']);

        $this->get(route('ordens-de-servico.index'))
            ->assertOk()
            ->assertSee('Limpeza de split')
            ->assertSee('Bruna Prado')
            ->assertDontSee('Cliente de outra empresa')
            ->assertDontSee('Carlos Souza');
    }

    public function test_new_organization_sees_the_empty_list(): void
    {
        $this->get(route('ordens-de-servico.index'))
            ->assertOk()
            ->assertSee('Nenhuma ordem de serviço ainda')
            ->assertDontSee('Carlos Souza');
    }

    public function test_other_organization_order_is_not_found(): void
    {
        $other = ServiceOrder::factory()->create();

        $this->get(route('ordens-de-servico.show', $other->id))->assertNotFound();
        $this->get(route('ordens-de-servico.edit', $other->id))->assertNotFound();
    }

    public function test_order_created_from_the_form_is_saved_for_the_whatsapp_contact(): void
    {
        $conversation = Conversation::factory()->for($this->account, 'whatsappAccount')->create();
        $contact = $conversation->contact;
        $contact->update(['profile_name' => 'Bruna', 'name' => null, 'address' => 'Rua das Flores, 10']);
        $product = Product::factory()->for($this->organization)->create(['name' => 'Suporte metálico', 'active' => true]);

        Livewire::test('pages::service-orders.form')
            ->call('chooseClient', $contact->id)
            ->assertSet('address', 'Rua das Flores, 10')
            ->set('service', '__outro')
            ->set('customService', 'Instalação de split')
            ->set('total', '1.250,00')
            ->call('addProduct', $product->id)
            ->call('save')
            ->assertHasNoErrors();

        $order = $this->organization->serviceOrders()->sole();
        $this->assertSame($contact->id, $order->contact_id);
        $this->assertSame('Bruna', $order->client_name);
        $this->assertSame('Instalação de split', $order->service);
        $this->assertSame(1250.0, $order->total);
        $this->assertSame([['name' => 'Suporte metálico', 'quantity' => 1]], $order->materials);
        $this->assertSame('Ordem criada', $order->history[0]['title']);

        // Quem recebe um serviço passa a ser cliente salvo.
        $this->assertSame('Bruna', $contact->fresh()->name);
        $this->assertSame('Cliente ativo', $contact->fresh()->status);

        $this->get(route('ordens-de-servico.show', $order->id))
            ->assertOk()
            ->assertSee('Instalação de split')
            ->assertSee(route('mensagens.show', $conversation->id), false)
            ->assertSee(route('clientes.show', $contact->id), false);
    }

    public function test_full_flow_schedule_start_and_complete_is_saved_in_the_database(): void
    {
        $contact = Contact::factory()->for($this->organization)->create(['name' => 'Bruna Prado']);
        $order = ServiceOrder::factory()->for($this->organization)->for($contact)->create(['service' => 'Limpeza de split']);

        Livewire::withQueryParams(['ordem' => $order->id])
            ->test('pages::agenda.form')
            ->assertSet('clientId', (string) $contact->id)
            ->set('date', '2026-12-14')
            ->set('time', '10:00')
            ->call('save')
            ->assertHasNoErrors();

        $appointment = $this->organization->appointments()->sole();
        $this->assertSame($order->id, $appointment->service_order_id);
        $this->assertSame($contact->id, $appointment->contact_id);
        $this->assertSame('Agendado', $order->fresh()->status);
        $this->assertSame('2026-12-14 10:00', $order->fresh()->scheduled_at->format('Y-m-d H:i'));

        Livewire::test('pages::service-orders.show', ['serviceOrder' => $order->id])
            ->assertSee(route('agenda.show', $appointment->id), false)
            ->call('start')
            ->assertSee('Serviço iniciado.')
            ->set('completionNotes', 'Tudo funcionando.')
            ->call('complete')
            ->assertSee('Serviço concluído.');

        $order->refresh();
        $this->assertSame('Concluído', $order->status);
        $this->assertSame('Tudo funcionando.', $order->completion_notes);
        $this->assertNotNull($order->started_at);
        $this->assertNotNull($order->completed_at);
        $this->assertSame(['Ordem criada', 'Serviço agendado', 'Serviço iniciado', 'Serviço concluído'], collect($order->history)->pluck('title')->all());
        $this->assertSame('Concluído', $appointment->fresh()->status);

        $this->get(route('clientes.show', $contact->id))
            ->assertSee(route('ordens-de-servico.show', $order->id), false)
            ->assertSee('Serviço concluído');
        $this->get(route('inicio'))->assertSee('R$ 450,00');
    }

    public function test_cancel_frees_the_agenda_and_reopen_waits_for_a_new_date(): void
    {
        $order = ServiceOrder::factory()->for($this->organization)->scheduled()->create();
        $appointment = Appointment::factory()->for($this->organization)->create([
            'contact_id' => $order->contact_id,
            'service_order_id' => $order->id,
            'starts_at' => $order->scheduled_at,
        ]);

        Livewire::test('pages::service-orders.show', ['serviceOrder' => $order->id])
            ->set('cancelReason', 'Cliente desistiu')
            ->call('cancel')
            ->assertSee('O horário na agenda ficou livre.')
            ->call('reopen');

        $this->assertSame('Cancelado', $appointment->fresh()->status);
        $this->assertSame('Aguardando execução', $order->fresh()->status);
        $this->assertNull($order->fresh()->scheduled_at);
    }

    public function test_photos_are_stored_and_only_shown_to_the_organization(): void
    {
        Storage::fake('local');
        $order = ServiceOrder::factory()->for($this->organization)->inProgress()->create();

        Livewire::test('pages::service-orders.show', ['serviceOrder' => $order->id])
            ->set('photoUploads', [UploadedFile::fake()->image('antes.jpg'), UploadedFile::fake()->image('depois.png')])
            ->assertSee('2 fotos adicionadas.');

        $photos = $order->fresh()->photos;
        $this->assertSame(['antes', 'depois'], array_column($photos, 'label'));
        Storage::disk('local')->assertExists($photos[0]['path']);

        $this->get(route('ordens-de-servico.foto', [$order->id, $photos[0]['id']]))->assertOk();

        $other = ServiceOrder::factory()->create(['photos' => [['id' => 1, 'label' => 'x', 'kind' => 'upload', 'path' => $photos[0]['path'], 'added_at' => now()->toIso8601String()]]]);
        $this->get(route('ordens-de-servico.foto', [$other->id, 1]))->assertNotFound();

        Livewire::test('pages::service-orders.show', ['serviceOrder' => $order->id])->call('removePhoto', $photos[0]['id']);

        Storage::disk('local')->assertMissing($photos[0]['path']);
        $this->assertCount(1, $order->fresh()->photos);
    }

    public function test_edit_changes_the_database(): void
    {
        $contact = Contact::factory()->for($this->organization)->create(['name' => 'Bruna Prado']);
        $order = ServiceOrder::factory()->for($this->organization)->for($contact)->create(['service' => 'Limpeza de split', 'total' => 200]);

        Livewire::test('pages::service-orders.form', ['serviceOrder' => $order->id])
            ->assertSet('total', '200,00')
            ->set('total', '260,00')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('ordens-de-servico.show', $order->id));

        $this->assertSame(260.0, $order->fresh()->total);
        $this->assertSame('Ordem alterada', last($order->fresh()->history)['title']);
    }

    public function test_agenda_shows_only_the_appointments_of_the_organization(): void
    {
        Appointment::factory()->for($this->organization)->create(['client_name' => 'Bruna Prado', 'starts_at' => now()->setTime(15, 0)]);
        Appointment::factory()->create(['client_name' => 'Cliente de outra empresa', 'starts_at' => now()->setTime(16, 0)]);

        $this->get(route('agenda.index'))
            ->assertOk()
            ->assertSee('Bruna Prado')
            ->assertDontSee('Cliente de outra empresa')
            ->assertDontSee('Carlos Souza');
    }
}
