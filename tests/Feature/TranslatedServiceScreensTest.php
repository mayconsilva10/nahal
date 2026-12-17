<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Contact;
use App\Models\Organization;
use App\Models\Product;
use App\Models\Quote;
use App\Models\Service;
use App\Models\ServiceOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Orçamentos, ordens de serviço, agenda e catálogo em espanhol: sem nenhum texto em português.
 * O texto que vai para o cliente final segue o idioma do assistente da organização.
 */
class TranslatedServiceScreensTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private Contact $client;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-14 09:00:00');
        config(['services.whatsapp.live_mode' => true]);
        $this->organization = Organization::factory()->inCountry('MX')->create(['activity' => 'Electricista']);
        $this->client = Contact::factory()->for($this->organization)->create(['name' => 'Juana Pérez', 'wa_id' => '5215512345678']);
        $this->signIn(User::factory()->for($this->organization)->create(['locale' => 'es']));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function emptyScreens(): array
    {
        return [
            'orçamentos' => ['orcamentos.index', 'Todavía no hay presupuestos'],
            'novo orçamento' => ['orcamentos.create', '¿Para quién es el presupuesto?'],
            'ordens de serviço' => ['ordens-de-servico.index', 'Todavía no hay órdenes de servicio'],
            'nova ordem de serviço' => ['ordens-de-servico.create', '¿Para quién es el servicio?'],
            'agenda' => ['agenda.index', 'No hay citas hoy'],
            'horários de trabalho' => ['agenda.hours', 'Tus horarios de trabajo'],
            'novo compromisso' => ['agenda.create', 'ServiceFlow te avisa si el horario ya está ocupado'],
            'catálogo' => ['servicos.index', 'No hay servicios registrados'],
            'novo serviço' => ['servicos.create', 'Solo el nombre es obligatorio'],
            'novo produto' => ['servicos.produtos.create', 'Nombre y precio son obligatorios'],
            'cadastrar por lista' => ['servicos.importar', 'Envía tu lista y registro todo de una vez'],
        ];
    }

    #[DataProvider('emptyScreens')]
    public function test_screen_in_spanish_has_no_portuguese_text(string $route, string $spanishPhrase): void
    {
        $response = $this->get(route($route), ['Accept-Language' => 'pt-BR'])->assertOk();

        $response->assertSee($spanishPhrase);
        $this->assertNoPortuguese($response);
    }

    public function test_working_hours_show_the_weekdays_in_spanish(): void
    {
        $this->get(route('agenda.hours'))->assertSeeInOrder(['Lunes', 'Martes', 'Viernes', 'Domingo']);
    }

    public function test_quote_list_and_details_in_spanish_translate_status_and_send_the_message_in_spanish(): void
    {
        $quote = Quote::factory()->for($this->organization)->for($this->client)->sent()->create([
            'client_name' => 'Juana Pérez',
            'items' => [['type' => 'custom', 'catalog_id' => null, 'name' => 'Cambio de contacto', 'quantity' => 2, 'unit_price' => 150.0]],
            'conditions' => 'Pago al terminar.',
        ]);

        $list = $this->get(route('orcamentos.index'))->assertOk();
        $list->assertSee('Esperando respuesta')->assertSee('Nuevo presupuesto');
        $this->assertNoPortuguese($list);

        $details = $this->get(route('orcamentos.show', $quote))->assertOk();
        $details->assertSee('Ítems del presupuesto')->assertSee('Seguimiento')->assertSee('Presupuesto creado')->assertSee('¿El cliente ya respondió?', false);
        $this->assertNoPortuguese($details);
    }

    public function test_quote_message_to_the_client_follows_the_assistant_language_not_the_screen(): void
    {
        $quote = Quote::factory()->for($this->organization)->for($this->client)->create(['client_name' => 'Juana Pérez']);
        $this->signIn(User::factory()->for($this->organization)->create(['locale' => 'pt_BR']));

        $this->get(route('orcamentos.show', $quote))->assertOk()
            ->assertSee('Itens do orçamento')
            ->assertSee('¡Hola, Juana! Aquí está el presupuesto de', false)
            ->assertSee('¿Puedo confirmar?', false);
    }

    public function test_quote_message_stays_in_portuguese_for_a_brazilian_assistant(): void
    {
        $this->organization->update(['assistant_locale' => 'pt_BR']);
        $quote = Quote::factory()->for($this->organization)->for($this->client)->create(['client_name' => 'Juana Pérez']);

        $this->get(route('orcamentos.show', $quote))->assertOk()
            ->assertSee('Ítems del presupuesto', false)
            ->assertSee('Olá, Juana! Segue o orçamento de', false)
            ->assertSee('Posso confirmar?');
    }

    public function test_service_order_details_in_spanish_translate_status_history_and_payment(): void
    {
        $order = ServiceOrder::factory()->for($this->organization)->for($this->client)->scheduled()->create([
            'client_name' => 'Juana Pérez',
            'service' => 'Cambio de contacto',
            'description' => 'Cambiar dos contactos de la cocina.',
        ]);

        $list = $this->get(route('ordens-de-servico.index'))->assertOk();
        $list->assertSee('Agendado')->assertSee('Nueva orden');
        $this->assertNoPortuguese($list);

        $details = $this->get(route('ordens-de-servico.show', $order))->assertOk();
        $details->assertSee('Qué hacer ahora')->assertSee('Orden creada')->assertSee('Falta cobrar')->assertSee('Registrar pago');
        $this->assertNoPortuguese($details);
    }

    public function test_appointment_details_and_agenda_in_spanish(): void
    {
        $appointment = Appointment::factory()->for($this->organization)->for($this->client)->create([
            'client_name' => 'Juana Pérez',
            'service' => 'Cambio de contacto',
            'starts_at' => now()->setTime(14, 0),
            'duration_minutes' => 90,
        ]);

        $agenda = $this->get(route('agenda.index'))->assertOk();
        $agenda->assertSee('Hoy')->assertSee('Cambio de contacto');
        $this->assertNoPortuguese($agenda);

        $details = $this->get(route('agenda.show', $appointment))->assertOk();
        $details->assertSee('1 hora y 30 minutos')->assertSee('El cliente confirmó')->assertSee('Cancelar cita');
        $this->assertNoPortuguese($details);
    }

    public function test_catalog_in_spanish_translates_price_type_duration_and_availability(): void
    {
        Service::factory()->for($this->organization)->create(['name' => 'Revisión eléctrica', 'price_type' => 'from', 'price' => 300, 'duration' => '1 hora e 30 minutos', 'category' => 'Manutenção']);
        Product::factory()->for($this->organization)->create(['name' => 'Contacto doble', 'availability' => 'Em falta']);

        $services = $this->get(route('servicos.index'))->assertOk();
        $services->assertSee('Desde')->assertSee('1 hora y 30 minutos')->assertSee('Activo');
        $this->assertNoPortuguese($services);

        $products = $this->get(route('servicos.index', ['aba' => 'produtos']))->assertOk();
        $products->assertSee('Agotado');
        $this->assertNoPortuguese($products);
    }
}
