<?php

namespace Database\Factories;

use App\Enums\PaymentMethod;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\ServiceOrder;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'service_order_id' => null,
            'contact_id' => null,
            'client_name' => fake()->name(),
            'amount' => 150,
            'method' => PaymentMethod::Pix,
            'paid_at' => now()->toDateString(),
            'notes' => null,
        ];
    }

    /**
     * Pagamento de uma ordem de serviço (mesma organização, cliente e nome da ordem).
     */
    public function forServiceOrder(ServiceOrder $order): static
    {
        return $this->state(fn (): array => [
            'organization_id' => $order->organization_id,
            'service_order_id' => $order->id,
            'contact_id' => $order->contact_id,
            'client_name' => $order->client_name,
        ]);
    }
}
