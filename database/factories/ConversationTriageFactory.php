<?php

namespace Database\Factories;

use App\Enums\TriageStatus;
use App\Models\Conversation;
use App\Models\ConversationTriage;
use App\Support\Triage\TriageTemplates;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ConversationTriage>
 */
class ConversationTriageFactory extends Factory
{
    /**
     * Ficha de ação trabalhista ainda sem respostas.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $template = TriageTemplates::find('trabalhista');

        return [
            'conversation_id' => Conversation::factory(),
            'triage_script_id' => null,
            'script_name' => $template['name'],
            'fields' => $template['fields'],
            'answers' => [],
            'status' => TriageStatus::Collecting,
            'summary' => null,
        ];
    }

    /**
     * Todas as perguntas obrigatórias respondidas (CPF válido).
     */
    public function ready(): static
    {
        return $this->state(fn (): array => [
            'answers' => [
                'nome_completo' => ['value' => 'Ana Paula Ferreira', 'valid' => true],
                'cpf' => ['value' => '529.982.247-25', 'valid' => true],
                'nome_da_empresa' => ['value' => 'Mercado Bom Preço', 'valid' => true],
                'data_em_que_saiu_da_empresa' => ['value' => '10/03/2026', 'valid' => true],
                'tinha_carteira_assinada' => ['value' => 'Sim', 'valid' => true],
                'como_foi_a_saida' => ['value' => 'Fui demitido', 'valid' => true],
            ],
            'status' => TriageStatus::Ready,
            'summary' => 'Demitida em março de 2026, com carteira assinada. Dentro do prazo de 2 anos.',
        ]);
    }
}
