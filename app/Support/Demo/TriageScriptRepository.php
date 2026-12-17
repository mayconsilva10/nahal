<?php

namespace App\Support\Demo;

use App\Support\Triage\TriageFields;
use App\Support\Triage\TriageTemplates;
use Illuminate\Support\Collection;

/**
 * Roteiros da ficha de triagem do profissional (o que o assistente pergunta e quando ele atende).
 *
 * Registro: id, name, fields (lista de {key, label, type, required, options}), accept_when, reject_when, active.
 */
class TriageScriptRepository extends DemoRepository
{
    /**
     * Roteiros ligados, que o assistente usa nas conversas.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function active(): Collection
    {
        return $this->all()->where('active', true)->sortBy('name')->values();
    }

    protected function collection(): string
    {
        return 'triage_scripts';
    }

    protected function seed(): array
    {
        $template = TriageTemplates::find('ar-condicionado');

        return [
            [
                'id' => 1,
                'name' => $template['name'],
                'fields' => TriageFields::clean($template['fields']),
                'accept_when' => 'Endereço em Campinas e região.',
                'reject_when' => $template['reject_when'],
                'active' => true,
            ],
        ];
    }
}
