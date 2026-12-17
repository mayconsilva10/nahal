<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\ServiceOrder;
use App\Models\WhatsAppAccount;
use App\Support\Demo\PaymentRepository;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class LivePaymentsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-14 09:00:00');
        config(['services.whatsapp.live_mode' => true]);
        $this->organization = WhatsAppAccount::factory()->create()->organization;
        $this->signIn($this->organization);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_payment_is_saved_for_the_organization_and_the_order_contact(): void
    {
        $order = ServiceOrder::factory()->for($this->organization)->create(['total' => 450]);

        Livewire::test('pages::service-orders.show', ['serviceOrder' => $order->id])
            ->call('openPaymentForm')
            ->assertSet('paymentAmount', '450,00')
            ->set('paymentAmount', '100,00')
            ->set('paymentMethod', 'Cartão')
            ->call('registerPayment')
            ->assertHasNoErrors()
            ->assertSee('Ainda falta receber R$ 350,00.');

        $payment = Payment::sole();
        $this->assertSame($this->organization->id, $payment->organization_id);
        $this->assertSame($order->id, $payment->service_order_id);
        $this->assertSame($order->contact_id, $payment->contact_id);
        $this->assertSame($order->client_name, $payment->client_name);
        $this->assertSame(100.0, $payment->amount);
        $this->assertSame(PaymentMethod::Card, $payment->method);
        $this->assertSame('2026-12-14', $payment->paid_at->toDateString());
    }

    public function test_payment_can_be_undone(): void
    {
        $order = ServiceOrder::factory()->for($this->organization)->create(['total' => 300]);
        $payment = Payment::factory()->forServiceOrder($order)->create(['amount' => 300]);

        Livewire::test('pages::service-orders.show', ['serviceOrder' => $order->id])
            ->assertSee('Pago')
            ->call('removePayment', $payment->id)
            ->assertSee('Pagamento desfeito.')
            ->assertSee('Falta receber');

        $this->assertModelMissing($payment);
    }

    public function test_organization_does_not_see_or_touch_payments_of_another_one(): void
    {
        $order = ServiceOrder::factory()->for($this->organization)->create(['total' => 300]);
        $otherOrder = ServiceOrder::factory()->create(['total' => 300]);
        $otherPayment = Payment::factory()->forServiceOrder($otherOrder)->create(['amount' => 123.45]);

        $payments = app(PaymentRepository::class);
        $this->assertTrue($payments->all()->isEmpty());
        $this->assertNull($payments->find($otherPayment->id));
        $this->assertSame(0.0, $payments->totalPaid($otherOrder->id));

        $payments->delete($otherPayment->id);
        $this->assertModelExists($otherPayment);

        Livewire::test('pages::service-orders.show', ['serviceOrder' => $order->id])
            ->call('removePayment', $otherPayment->id)
            ->assertDontSee('Pagamento desfeito.')
            ->assertDontSee('R$ 123,45');
        $this->assertModelExists($otherPayment);

        $this->expectException(ModelNotFoundException::class);
        $payments->register(['id' => $otherOrder->id, 'client_id' => null, 'client_name' => 'Outro', 'total' => 300], 50, PaymentMethod::Pix, now());
    }
}
