<?php

namespace App\Support\Privacy;

use App\Models\Conversation;
use App\Models\Organization;
use Illuminate\Support\Arr;

/**
 * "Baixar meus dados" (LGPD art. 18 / RGPD art. 15 e 20): reúne tudo o que o ServiceFlow guarda da organização
 * em um arquivo simples (JSON). Só dados da própria organização; senhas, tokens e segredos nunca entram.
 */
class OrganizationDataExport
{
    /**
     * Campos que nunca saem no arquivo, mesmo que algum modelo deixe de escondê-los.
     *
     * @var list<string>
     */
    private const SECRET_FIELDS = ['password', 'remember_token', 'access_token', 'two_factor_secret', 'two_factor_recovery_codes'];

    /**
     * @return array<string, mixed>
     */
    public function build(Organization $organization): array
    {
        return [
            'exported_at' => now()->toIso8601String(),
            'organization' => $this->clean($organization->toArray()),
            'users' => $this->rows($organization->users()->get()->toArray()),
            'whatsapp_numbers' => $this->rows($organization->whatsappAccounts()->get()->toArray()),
            'contacts' => $this->rows($organization->contacts()->get()->toArray()),
            'conversations' => $organization->conversations()
                ->with(['messages' => fn ($query) => $query->orderBy('id'), 'triage'])
                ->orderBy('id')
                ->get()
                ->map(fn (Conversation $conversation): array => $this->clean($conversation->toArray()))
                ->all(),
            'services' => $this->rows($organization->services()->get()->toArray()),
            'products' => $this->rows($organization->products()->get()->toArray()),
            'triage_scripts' => $this->rows($organization->triageScripts()->get()->toArray()),
            'quotes' => $this->rows($organization->quotes()->get()->toArray()),
            'service_orders' => $this->rows($organization->serviceOrders()->get()->toArray()),
            'appointments' => $this->rows($organization->appointments()->get()->toArray()),
            'payments' => $this->rows($organization->payments()->get()->toArray()),
            'expenses' => $this->rows($organization->expenses()->get()->toArray()),
            'plan_charges' => $this->rows($organization->subscriptionCharges()->get()->toArray()),
        ];
    }

    public function fileName(): string
    {
        return 'serviceflow-'.now()->format('Y-m-d').'.json';
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function rows(array $rows): array
    {
        return array_values(array_map(fn (array $row): array => $this->clean($row), $rows));
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function clean(array $row): array
    {
        $row = Arr::except($row, self::SECRET_FIELDS);

        foreach ($row as $key => $value) {
            if (is_array($value) && array_is_list($value) && isset($value[0]) && is_array($value[0])) {
                $row[$key] = $this->rows($value);
            } elseif (is_array($value) && ! array_is_list($value)) {
                $row[$key] = $this->clean($value);
            }
        }

        return $row;
    }
}
