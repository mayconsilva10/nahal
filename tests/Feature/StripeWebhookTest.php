<?php

namespace Tests\Feature;

use App\Enums\ChargeStatus;
use App\Enums\PlanPauseReason;
use App\Enums\PlanStatus;
use App\Models\Organization;
use App\Models\SubscriptionCharge;
use App\Models\WebhookFailure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class StripeWebhookTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'whsec_test_secret';

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-01 09:00:00');
        config(['cashier.webhook.secret' => self::SECRET]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_approved_payment_activates_the_plan_records_the_charge_and_starts_the_cycle(): void
    {
        $organization = $this->customer('cus_brl');

        Carbon::setTestNow('2026-12-05 10:00:00');
        $this->sendWebhook($this->invoiceEvent('invoice.payment_succeeded', 'cus_brl', [
            'id' => 'in_first',
            'amount_paid' => 6900,
            'currency' => 'brl',
            'billing_reason' => 'subscription_create',
            'period_start' => Carbon::parse('2026-12-05 10:00:00')->timestamp,
        ]))->assertOk();

        $organization->refresh();
        $this->assertSame(PlanStatus::Active, $organization->plan_status);
        $this->assertTrue($organization->billing_cycle_started_at->equalTo(Carbon::parse('2026-12-05 10:00:00')));

        $charge = SubscriptionCharge::sole();
        $this->assertSame($organization->id, $charge->organization_id);
        $this->assertSame(ChargeStatus::Paid, $charge->status);
        $this->assertSame(6900, $charge->amount);
        $this->assertSame('BRL', $charge->currency);
        $this->assertSame('card', $charge->payment_method);
        $this->assertSame('in_first', $charge->stripe_invoice_id);
        $this->assertSame(0, $charge->discount_amount);
    }

    public function test_approved_payment_keeps_a_pause_made_by_the_team(): void
    {
        $organization = Organization::factory()->paused(PlanPauseReason::Admin)->create(['stripe_id' => 'cus_brl']);

        $this->sendWebhook($this->invoiceEvent('invoice.payment_succeeded', 'cus_brl', [
            'id' => 'in_admin_paused',
            'amount_paid' => 6900,
            'currency' => 'brl',
        ]))->assertOk();

        $organization->refresh();
        $this->assertSame(PlanStatus::Paused, $organization->plan_status);
        $this->assertSame(PlanPauseReason::Admin, $organization->plan_pause_reason);
        $this->assertSame(ChargeStatus::Paid, SubscriptionCharge::sole()->status);
    }

    public function test_each_renewal_starts_a_new_cycle_and_resent_events_are_recorded_once(): void
    {
        $organization = $this->customer('cus_brl');
        $renewal = $this->invoiceEvent('invoice.payment_succeeded', 'cus_brl', [
            'id' => 'in_renewal',
            'amount_paid' => 6900,
            'currency' => 'brl',
            'billing_reason' => 'subscription_cycle',
            'period_start' => Carbon::parse('2027-01-05 10:00:00')->timestamp,
        ]);

        $this->sendWebhook($renewal)->assertOk();
        $this->sendWebhook($renewal)->assertOk();

        $this->assertSame(1, SubscriptionCharge::count());
        $this->assertTrue($organization->refresh()->billing_cycle_started_at->equalTo(Carbon::parse('2027-01-05 10:00:00')));

        // Aviso antigo que chega atrasado não volta o ciclo para trás
        $this->sendWebhook($this->invoiceEvent('invoice.payment_succeeded', 'cus_brl', [
            'id' => 'in_old',
            'amount_paid' => 6900,
            'currency' => 'brl',
            'billing_reason' => 'subscription_cycle',
            'period_start' => Carbon::parse('2026-12-05 10:00:00')->timestamp,
        ]))->assertOk();

        $this->assertTrue($organization->refresh()->billing_cycle_started_at->equalTo(Carbon::parse('2027-01-05 10:00:00')));
    }

    public function test_declined_payment_is_recorded_without_activating_the_plan(): void
    {
        $organization = $this->customer('cus_brl');

        $this->sendWebhook($this->invoiceEvent('invoice.payment_failed', 'cus_brl', [
            'id' => 'in_declined',
            'amount_due' => 6900,
            'currency' => 'brl',
            'billing_reason' => 'subscription_create',
        ]))->assertOk();

        $this->assertSame(PlanStatus::Trial, $organization->refresh()->plan_status);
        $this->assertTrue($organization->billing_cycle_started_at->equalTo(Carbon::parse('2026-12-01 09:00:00')));

        $charge = SubscriptionCharge::sole();
        $this->assertSame(ChargeStatus::Failed, $charge->status);
        $this->assertSame(6900, $charge->amount);
    }

    public function test_charges_keep_the_currency_and_discount_of_each_country(): void
    {
        $spain = $this->customer('cus_eur', 'ES');
        $mexico = $this->customer('cus_usd', 'MX');

        $this->sendWebhook($this->invoiceEvent('invoice.payment_succeeded', 'cus_eur', [
            'id' => 'in_eur',
            'amount_paid' => 1000,
            'currency' => 'eur',
            'billing_reason' => 'subscription_create',
            'total_discount_amounts' => [['amount' => 400, 'discount' => 'di_coupon']],
        ]))->assertOk();
        $this->sendWebhook($this->invoiceEvent('invoice.payment_succeeded', 'cus_usd', [
            'id' => 'in_usd',
            'amount_paid' => 1400,
            'currency' => 'usd',
            'billing_reason' => 'subscription_create',
        ]))->assertOk();

        $euro = $spain->subscriptionCharges()->sole();
        $this->assertSame('EUR', $euro->currency);
        $this->assertSame(1000, $euro->amount);
        $this->assertSame(400, $euro->discount_amount);
        $this->assertSame('di_coupon', $euro->stripe_discount_id);

        $dollar = $mexico->subscriptionCharges()->sole();
        $this->assertSame('USD', $dollar->currency);
        $this->assertSame(1400, $dollar->amount);
    }

    public function test_invalid_signature_is_refused_and_recorded(): void
    {
        $organization = $this->customer('cus_brl');
        $event = $this->invoiceEvent('invoice.payment_succeeded', 'cus_brl', ['id' => 'in_fake', 'amount_paid' => 6900, 'currency' => 'brl']);

        $this->sendWebhook($event, 'whsec_wrong_secret')->assertForbidden();

        $this->assertSame(PlanStatus::Trial, $organization->refresh()->plan_status);
        $this->assertSame(0, SubscriptionCharge::count());

        $failure = WebhookFailure::sole();
        $this->assertSame('stripe', $failure->source);
        $this->assertSame('invoice.payment_succeeded', $failure->event_type);
        $this->assertStringContainsString('Assinatura inválida', $failure->reason);
    }

    public function test_webhook_is_refused_when_the_secret_is_not_configured(): void
    {
        $this->customer('cus_brl');
        $event = $this->invoiceEvent('invoice.payment_succeeded', 'cus_brl', ['id' => 'in_x', 'amount_paid' => 6900, 'currency' => 'brl']);
        config(['cashier.webhook.secret' => null]);

        $this->sendWebhook($event)->assertForbidden();

        $this->assertSame(0, SubscriptionCharge::count());
        $this->assertSame(1, WebhookFailure::count());
    }

    public function test_event_from_an_unknown_customer_is_recorded_as_a_failure(): void
    {
        $this->customer('cus_brl');

        $this->sendWebhook($this->invoiceEvent('invoice.payment_succeeded', 'cus_unknown', [
            'id' => 'in_unknown',
            'amount_paid' => 6900,
            'currency' => 'brl',
        ]))->assertOk();

        $this->assertSame(0, SubscriptionCharge::count());
        $this->assertSame('Cliente do Stripe sem organização.', WebhookFailure::sole()->reason);
    }

    public function test_subscription_created_event_belongs_to_the_organization(): void
    {
        $organization = $this->customer('cus_brl');
        $other = $this->customer('cus_other');

        $this->sendWebhook([
            'id' => 'evt_sub',
            'type' => 'customer.subscription.created',
            'data' => ['object' => [
                'id' => 'sub_123',
                'customer' => 'cus_brl',
                'status' => 'active',
                'metadata' => ['organization_id' => $organization->id],
                'items' => ['data' => [[
                    'id' => 'si_123',
                    'quantity' => 1,
                    'price' => ['id' => 'price_brl_test', 'product' => 'prod_plan'],
                ]]],
            ]],
        ])->assertOk();

        $this->assertTrue($organization->refresh()->subscribed('default'));
        $this->assertFalse($other->refresh()->subscribed('default'));
    }

    private function customer(string $stripeId, string $country = 'BR'): Organization
    {
        return Organization::factory()->inCountry($country)->create(['stripe_id' => $stripeId]);
    }

    /**
     * @param  array<string, mixed>  $invoice
     * @return array<string, mixed>
     */
    private function invoiceEvent(string $type, string $customer, array $invoice): array
    {
        $periodStart = $invoice['period_start'] ?? now()->timestamp;
        unset($invoice['period_start']);

        return [
            'id' => 'evt_'.$invoice['id'],
            'type' => $type,
            'data' => ['object' => array_merge([
                'object' => 'invoice',
                'customer' => $customer,
                'created' => now()->timestamp,
                'status_transitions' => ['paid_at' => now()->timestamp],
                'lines' => ['data' => [['period' => ['start' => $periodStart, 'end' => Carbon::createFromTimestamp($periodStart)->addMonth()->timestamp]]]],
            ], $invoice)],
        ];
    }

    /**
     * Envia o aviso assinado como o Stripe faz (cabeçalho Stripe-Signature com HMAC-SHA256).
     *
     * @param  array<string, mixed>  $event
     */
    private function sendWebhook(array $event, string $secret = self::SECRET): TestResponse
    {
        $payload = (string) json_encode($event);
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$payload, $secret);

        return $this->call('POST', route('cashier.webhook'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
        ], $payload);
    }
}
