<?php

namespace Database\Factories;

use App\Models\Organization;
use App\Models\TriageScript;
use App\Support\Triage\TriageTemplates;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TriageScript>
 */
class TriageScriptFactory extends Factory
{
    /**
     * Roteiro de ação trabalhista (nome, CPF, empresa, data de saída, carteira assinada, como foi a saída).
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $template = TriageTemplates::find('trabalhista');

        return [
            'organization_id' => Organization::factory(),
            'name' => $template['name'],
            'fields' => $template['fields'],
            'accept_when' => $template['accept_when'],
            'reject_when' => $template['reject_when'],
            'active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['active' => false]);
    }

    /**
     * Roteiro de instalação de ar-condicionado (com pergunta de foto).
     */
    public function airConditioning(): static
    {
        $template = TriageTemplates::find('ar-condicionado');

        return $this->state(fn (): array => [
            'name' => $template['name'],
            'fields' => $template['fields'],
            'accept_when' => $template['accept_when'],
            'reject_when' => $template['reject_when'],
        ]);
    }
}
