<?php

namespace Database\Factories;

use App\Enums\PlanPauseReason;
use App\Enums\PlanStatus;
use App\Models\Organization;
use App\Support\Localization;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Organization>
 */
class OrganizationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->company(),
            'country' => 'BR',
            'currency' => 'BRL',
            'timezone' => 'America/Sao_Paulo',
            'assistant_locale' => 'pt_BR',
        ];
    }

    /**
     * Organização de outro país, com moeda, fuso e idioma do assistente desse país.
     */
    public function inCountry(string $countryCode): static
    {
        $country = Localization::country($countryCode);

        return $this->state(fn (): array => [
            'country' => $countryCode,
            'currency' => $country['currency'],
            'timezone' => $country['timezone'],
            'assistant_locale' => $country['locale'],
        ]);
    }

    /**
     * Organização que já paga o plano.
     */
    public function active(): static
    {
        return $this->state(fn (): array => [
            'plan_status' => PlanStatus::Active,
            'trial_ends_at' => null,
        ]);
    }

    /**
     * Organização com o assistente pausado.
     */
    public function paused(PlanPauseReason $reason = PlanPauseReason::PaymentFailed): static
    {
        return $this->state(fn (): array => [
            'plan_status' => PlanStatus::Paused,
            'plan_pause_reason' => $reason,
            'plan_paused_at' => now(),
        ]);
    }
}
