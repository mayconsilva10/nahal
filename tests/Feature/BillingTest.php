<?php

namespace Tests\Feature;

use App\Enums\PlanStatus;
use App\Models\Organization;
use App\Models\User;
use App\Support\Billing\Plan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Cashier\Cashier;
use Livewire\Livewire;
use Tests\TestCase;

class BillingTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_registration_starts_a_fourteen_day_free_trial_without_a_card(): void
    {
        Carbon::setTestNow('2026-12-16 10:00:00');

        Livewire::test('pages::auth.register')
            ->set('name', 'Ana Paula Costa')
            ->set('phone', '(11) 98765-4321')
            ->set('email', 'ana@exemplo.com')
            ->set('password', 'senha-forte-1')
            ->set('password_confirmation', 'senha-forte-1')
            ->set('businessName', 'Ana Elétrica')
            ->set('activity', __('Eletricista'))
            ->set('city', 'Campinas')
            ->set('step', 4)
            ->set('country', 'BR')
            ->call('nextStep')
            ->assertHasNoErrors();

        $organization = User::query()->sole()->organization;

        $this->assertSame(PlanStatus::Trial, $organization->plan_status);
        $this->assertTrue($organization->trial_ends_at->equalTo(Carbon::parse('2026-12-30 10:00:00')));
        $this->assertTrue($organization->billing_cycle_started_at->equalTo(Carbon::parse('2026-12-16 10:00:00')));
        $this->assertTrue($organization->onGenericTrial());
        $this->assertNull($organization->stripe_id);
        $this->assertSame(14, $organization->trialDaysLeft());
    }

    public function test_trial_days_left_counts_down_and_ends(): void
    {
        Carbon::setTestNow('2026-12-01 09:00:00');
        $organization = Organization::factory()->create();

        Carbon::setTestNow('2026-12-11 09:00:00');
        $this->assertSame(4, $organization->trialDaysLeft());
        $this->assertTrue($organization->onTrial());

        Carbon::setTestNow('2026-12-15 09:00:01');
        $this->assertSame(0, $organization->trialDaysLeft());
        $this->assertFalse($organization->onTrial());
    }

    public function test_each_country_pays_the_price_of_its_currency(): void
    {
        config([
            'billing.prices.BRL.stripe_price' => 'price_brl',
            'billing.prices.USD.stripe_price' => 'price_usd',
            'billing.prices.EUR.stripe_price' => 'price_eur',
        ]);

        $expected = [
            'BR' => ['BRL', 69, 'price_brl', 'R$ 69'],
            'MX' => ['USD', 14, 'price_usd', 'USD 14'],
            'CO' => ['USD', 14, 'price_usd', 'US$ 14'],
            'ES' => ['EUR', 14, 'price_eur', '14 €'],
        ];

        foreach ($expected as $country => [$currency, $amount, $stripePrice, $formatted]) {
            $organization = Organization::factory()->create([
                'country' => $country,
                'currency' => config("serviceflow.countries.{$country}.currency"),
            ]);

            $this->assertSame($currency, Plan::currencyFor($organization), $country);
            $this->assertSame($amount, Plan::amountFor($organization), $country);
            $this->assertSame($stripePrice, Plan::stripePriceFor($organization), $country);
            $this->assertSame($formatted, Plan::formattedPriceFor($organization), $country);
            $this->assertSame(strtolower($currency), $organization->preferredCurrency(), $country);
        }
    }

    public function test_unknown_currency_falls_back_to_the_default_price_and_missing_price_id_is_null(): void
    {
        config(['billing.prices.BRL.stripe_price' => null]);
        $organization = Organization::factory()->create(['country' => 'BR', 'currency' => 'ARS']);

        $this->assertSame('BRL', Plan::currencyFor($organization));
        $this->assertNull(Plan::stripePriceFor($organization));
    }

    public function test_conversation_limit_and_warning_come_from_config(): void
    {
        $this->assertSame(300, Plan::conversationLimit());
        $this->assertSame(240, Plan::conversationWarningThreshold());
        $this->assertSame(14, Plan::trialDays());
        $this->assertSame(10, Plan::trialWarningDay());
    }

    public function test_the_organization_is_the_billable_customer_and_subscriptions_are_isolated(): void
    {
        $this->assertSame(Organization::class, Cashier::$customerModel);

        $mine = Organization::factory()->create(['stripe_id' => 'cus_mine']);
        $other = Organization::factory()->create(['stripe_id' => 'cus_other']);

        $mine->subscriptions()->create([
            'type' => 'default',
            'stripe_id' => 'sub_mine',
            'stripe_status' => 'active',
            'stripe_price' => 'price_brl',
        ]);

        $this->assertTrue($mine->subscribed());
        $this->assertFalse($other->subscribed());
        $this->assertSame($mine->id, $mine->subscription()->owner->id);
        $this->assertSame($mine->id, Cashier::findBillable('cus_mine')->id);
    }
}
