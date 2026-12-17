<?php

namespace Tests\Feature;

use App\Support\Demo\PaymentRepository;
use App\Support\Demo\ServiceOrderRepository;
use Carbon\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class PaymentsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-14 09:00:00');
        $this->signIn();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_demo_orders_show_paid_partially_paid_and_unpaid_situations(): void
    {
        $payments = app(PaymentRepository::class);
        $orders = app(ServiceOrderRepository::class);

        $this->assertSame('Pago', $payments->situation($orders->find(4)));
        $this->assertSame('Pago', $payments->situation($orders->find(5)));
        $this->assertSame('Pago em parte', $payments->situation($orders->find(7)));
        $this->assertSame(150.0, $payments->remaining($orders->find(7)));
        $this->assertSame('Falta receber', $payments->situation($orders->find(6)));

        $this->get(route('ordens-de-servico.show', 5))
            ->assertOk()
            ->assertSee('data-situacao-pagamento', false)
            ->assertSee('R$ 1.250,00')
            ->assertSee('Transferência')
            ->assertDontSee('data-acao="registrar-pagamento"', false);

        $this->get(route('ordens-de-servico.show', 6))
            ->assertOk()
            ->assertSee('Falta receber')
            ->assertSee('Nenhum pagamento registrado ainda.')
            ->assertSee('data-acao="registrar-pagamento"', false);
    }

    public function test_full_payment_is_registered_with_the_remaining_amount_already_filled(): void
    {
        Livewire::test('pages::service-orders.show', ['serviceOrder' => 6])
            ->call('openPaymentForm')
            ->assertSet('paymentAmount', '720,00')
            ->assertSet('paymentMethod', 'Pix')
            ->assertSet('paymentDate', '2026-12-14')
            ->call('registerPayment')
            ->assertHasNoErrors()
            ->assertSee('Pagamento registrado. Serviço todo pago.')
            ->assertSet('showPaymentForm', false);

        $payment = app(PaymentRepository::class)->forServiceOrder(6)->sole();
        $this->assertSame(720.0, $payment['amount']);
        $this->assertSame('Pix', $payment['method']);
        $this->assertSame('Roberto Alves', $payment['client_name']);
        $this->assertSame('2026-12-14', $payment['paid_at']->toDateString());
        $this->assertSame('Pago', app(PaymentRepository::class)->situation(app(ServiceOrderRepository::class)->find(6)));
    }

    public function test_partial_payment_leaves_the_rest_to_receive(): void
    {
        Livewire::test('pages::service-orders.show', ['serviceOrder' => 1])
            ->call('openPaymentForm')
            ->set('paymentAmount', '200,00')
            ->set('paymentMethod', 'Dinheiro')
            ->set('paymentDate', '2026-12-13')
            ->call('registerPayment')
            ->assertHasNoErrors()
            ->assertSee('Pagamento registrado. Ainda falta receber R$ 330,00.')
            ->assertSee('Pago em parte')
            ->assertSee('13/12/2026');

        $order = app(ServiceOrderRepository::class)->find(1);
        $this->assertSame(200.0, app(PaymentRepository::class)->totalPaid(1));
        $this->assertSame(330.0, app(PaymentRepository::class)->remaining($order));
    }

    public function test_payment_form_validates_amount_method_and_date(): void
    {
        $component = Livewire::test('pages::service-orders.show', ['serviceOrder' => 6])->call('openPaymentForm');

        $component->set('paymentAmount', '0,00')->call('registerPayment')->assertHasErrors('paymentAmount');
        $component->set('paymentAmount', 'abc')->call('registerPayment')->assertHasErrors('paymentAmount');
        $component->set('paymentAmount', '100,00')->set('paymentMethod', 'Cheque')->call('registerPayment')->assertHasErrors('paymentMethod');
        $component->set('paymentMethod', 'Pix')->set('paymentDate', '2026-12-15')->call('registerPayment')->assertHasErrors('paymentDate');

        $this->assertTrue(app(PaymentRepository::class)->forServiceOrder(6)->isEmpty());
    }

    public function test_amount_above_what_is_missing_needs_confirmation(): void
    {
        $component = Livewire::test('pages::service-orders.show', ['serviceOrder' => 7])
            ->call('openPaymentForm')
            ->assertSet('paymentAmount', '150,00')
            ->set('paymentAmount', '200,00')
            ->call('registerPayment')
            ->assertHasErrors('paymentAmount')
            ->assertSee('É mais do que falta receber (R$ 150,00).')
            ->assertSet('askOverpaymentConfirmation', true);

        $this->assertSame(150.0, app(PaymentRepository::class)->totalPaid(7));

        $component->set('confirmOverpayment', true)
            ->call('registerPayment')
            ->assertHasNoErrors()
            ->assertSee('Serviço todo pago.');

        $this->assertSame(350.0, app(PaymentRepository::class)->totalPaid(7));
    }

    public function test_payment_can_be_undone_only_from_its_own_order(): void
    {
        Livewire::test('pages::service-orders.show', ['serviceOrder' => 7])
            ->call('removePayment', 1)
            ->assertDontSee('Pagamento desfeito.')
            ->call('removePayment', 4)
            ->assertSee('Pagamento desfeito.')
            ->assertSee('Nenhum pagamento registrado ainda.');

        $payments = app(PaymentRepository::class);
        $this->assertNotNull($payments->find(1));
        $this->assertSame('Falta receber', $payments->situation(app(ServiceOrderRepository::class)->find(7)));
    }

    public function test_cancelled_order_has_no_payment_block(): void
    {
        app(ServiceOrderRepository::class)->cancel(3, 'Cliente desistiu.');

        Livewire::test('pages::service-orders.show', ['serviceOrder' => 3])
            ->assertDontSee('data-pagamento', false)
            ->call('openPaymentForm')
            ->assertSet('showPaymentForm', false)
            ->set('paymentAmount', '50,00')
            ->call('registerPayment');

        $this->assertTrue(app(PaymentRepository::class)->forServiceOrder(3)->isEmpty());
    }
}
