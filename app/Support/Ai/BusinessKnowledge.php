<?php

namespace App\Support\Ai;

use App\Enums\TriageFieldType;
use App\Models\Organization;
use App\Models\Product;
use App\Models\Service;
use App\Models\TriageScript;
use App\Support\Demo\AssistantSettingsRepository;
use App\Support\Demo\BusinessRepository;
use App\Support\Demo\InterviewRepository;
use App\Support\Demo\InterviewScript;
use App\Support\Demo\ProductRepository;
use App\Support\Demo\ServiceRepository;
use App\Support\Formatter;

/**
 * Texto com tudo o que o prestador ensinou (cadastro, entrevista, regras extras, guia e catálogo ativo),
 * enviado à IA para responder aos clientes. O mesmo texto serve às conversas reais e ao teste do assistente.
 */
class BusinessKnowledge
{
    public function __construct(private InterviewScript $script) {}

    /**
     * Conhecimento de uma organização real (usado nas conversas do WhatsApp).
     */
    public function forOrganization(Organization $organization): string
    {
        $scripts = $organization->triageScripts()->where('active', true)->orderBy('name')->get()
            ->map(fn (TriageScript $script): array => $script->attributesToArray())->all();

        return $this->describe(
            [
                'business_name' => $organization->name,
                'activity' => $organization->activity,
                'owner_name' => $organization->owner_name,
                'city' => $organization->city,
                'region' => $organization->region,
                'services_summary' => $organization->services_summary,
                ...$organization->only([
                    'legal_name', 'document', 'instagram', 'facebook', 'website',
                    'zip_code', 'street', 'address_number', 'address_complement', 'neighborhood', 'share_address',
                ]),
            ],
            $organization->interview ?? [],
            $organization->services()->where('active', true)->orderBy('name')->get()->map(fn (Service $service): array => $service->attributesToArray())->all(),
            $organization->products()->where('active', true)->orderBy('name')->get()->map(fn (Product $product): array => $product->attributesToArray())->all(),
            AssistantSettingsRepository::resolve($organization->assistant_permissions ?? []),
        ).$this->describeTriageScripts($scripts);
    }

    /**
     * Roteiros da ficha de triagem: o que perguntar aos clientes e quando o profissional atende ou não.
     *
     * @param  list<array<string, mixed>>  $scripts
     */
    public function describeTriageScripts(array $scripts): string
    {
        if ($scripts === []) {
            return '';
        }

        $lines = ['', '', '## Fichas de triagem (o que perguntar aos clientes antes de passar para o prestador)'];

        foreach ($scripts as $script) {
            $lines[] = "### Roteiro \"{$script['name']}\"";

            foreach ($script['fields'] as $field) {
                $type = TriageFieldType::tryFrom($field['type'])?->label() ?? 'Texto';
                $options = ($field['options'] ?? []) !== [] ? ' (opções: '.implode(', ', $field['options']).')' : '';
                $required = $field['required'] ? 'obrigatório' : 'opcional';
                $lines[] = "- [{$field['key']}] {$field['label']}: {$type}{$options}, {$required}";
            }

            if (filled($script['accept_when'] ?? null)) {
                $lines[] = "Atende quando: {$script['accept_when']}";
            }

            if (filled($script['reject_when'] ?? null)) {
                $lines[] = "Não atende quando: {$script['reject_when']}";
            }
        }

        return implode("\n", $lines);
    }

    /**
     * Conhecimento do negócio aberto nas telas (organização real ou demonstração).
     */
    public function forCurrentBusiness(BusinessRepository $business, InterviewRepository $interviews, ServiceRepository $services, ProductRepository $products, AssistantSettingsRepository $settings): string
    {
        return $this->describe(
            $business->profile(),
            $interviews->state(),
            $services->active()->sortBy('name')->values()->all(),
            $products->active()->sortBy('name')->values()->all(),
            $settings->permissions(),
        );
    }

    /**
     * @param  array<string, mixed>  $profile
     * @param  array<string, mixed>  $interview
     * @param  list<array<string, mixed>>  $services
     * @param  list<array<string, mixed>>  $products
     * @param  array<string, bool>  $permissions  permissões do assistente (vazio = padrão, todas liberadas)
     */
    public function describe(array $profile, array $interview, array $services, array $products, array $permissions = []): string
    {
        $lines = ['## Negócio', 'Nome: '.($profile['business_name'] ?? '')];

        foreach ([
            'Atividade' => $profile['activity'] ?? null,
            'Responsável' => $profile['owner_name'] ?? null,
            'Cidade' => $profile['city'] ?? null,
            'Região atendida' => $profile['region'] ?? null,
            'Resumo dos serviços' => $profile['services_summary'] ?? null,
            'Razão social' => $profile['legal_name'] ?? null,
            'CNPJ' => $profile['document'] ?? null,
            'Instagram' => $profile['instagram'] ?? null,
            'Facebook' => $profile['facebook'] ?? null,
            'Site' => $profile['website'] ?? null,
        ] as $label => $value) {
            if (filled($value)) {
                $lines[] = "{$label}: {$value}";
            }
        }

        array_push($lines, ...$this->describeAddress($profile));

        $answers = $interview['answers'] ?? [];
        $confirmed = [];
        $pending = [];

        foreach ($this->script->questions() as $id => $question) {
            if (($answers[$id]['status'] ?? null) === InterviewScript::STATUS_CONFIRMED) {
                $confirmed[] = "- {$question['label']}: {$answers[$id]['summary']}";
            } else {
                $pending[] = mb_strtolower($question['label']);
            }
        }

        $lines[] = '';
        $lines[] = '## O que o prestador ensinou';
        array_push($lines, ...($confirmed !== [] ? $confirmed : ['(nada confirmado ainda)']));
        $lines[] = 'Assuntos sem informação (não responda sobre eles; diga que vai confirmar): '.($pending !== [] ? implode(', ', $pending) : 'nenhum');

        $extras = $interview['extras'] ?? [];

        if ($extras !== []) {
            $lines[] = '';
            $lines[] = '## Outras regras ensinadas pelo prestador (valem mais que o guia de atendimento)';

            foreach ($extras as $extra) {
                $lines[] = "- {$extra['text']}";
            }
        }

        $guide = $interview['guide']['instructions'] ?? [];

        if ($guide !== []) {
            $lines[] = '';
            $lines[] = '## Guia de atendimento';

            foreach ($guide as $instruction) {
                $lines[] = "- {$instruction}";
            }
        }

        array_push($lines, '', ...$this->describePermissions(AssistantSettingsRepository::resolve($permissions)));

        $lines[] = '';
        $lines[] = '## Serviços oferecidos';

        if ($services === []) {
            $lines[] = '(nenhum serviço cadastrado: não informe preços)';
        }

        foreach ($services as $service) {
            $lines[] = $this->describeService($service);
        }

        if ($products !== []) {
            $lines[] = '';
            $lines[] = '## Produtos à venda';

            foreach ($products as $product) {
                $lines[] = $this->describeProduct($product);
            }
        }

        return implode("\n", $lines);
    }

    /**
     * Endereço do negócio; só vai para o cliente quando o prestador deixou.
     *
     * @param  array<string, mixed>  $profile
     * @return list<string>
     */
    private function describeAddress(array $profile): array
    {
        $street = trim(implode(', ', array_filter([
            $profile['street'] ?? null,
            $profile['address_number'] ?? null,
            $profile['address_complement'] ?? null,
        ], fn (mixed $part): bool => filled($part))));

        if ($street === '') {
            return [];
        }

        $address = implode(' - ', array_filter([
            $street,
            $profile['neighborhood'] ?? null,
            $profile['city'] ?? null,
            filled($profile['zip_code'] ?? null) ? "CEP {$profile['zip_code']}" : null,
        ], fn (mixed $part): bool => filled($part)));

        return [
            "Endereço: {$address}",
            ($profile['share_address'] ?? false)
                ? 'O cliente pode ir até este endereço: passe-o quando ele perguntar onde fica.'
                : 'Este endereço é só para você saber: não passe ao cliente; se ele pedir, diga que o prestador vai confirmar.',
        ];
    }

    /**
     * O que o prestador deixou o assistente fazer sozinho; o resto vira atendimento humano.
     *
     * @param  array<string, bool>  $permissions
     * @return list<string>
     */
    private function describePermissions(array $permissions): array
    {
        $allowed = [];
        $denied = [];

        foreach ($permissions as $key => $isAllowed) {
            $instruction = AssistantSettingsRepository::PERMISSIONS[$key]['instruction'];
            if ($isAllowed) {
                $allowed[] = $instruction;
            } else {
                $denied[] = $instruction;
            }
        }

        $lines = ['## Permissões dadas pelo prestador'];

        if ($allowed !== []) {
            $lines[] = 'Pode: '.implode('; ', $allowed).'.';
        }

        if ($denied !== []) {
            $lines[] = 'NÃO pode: '.implode('; ', $denied).'. Quando a conversa precisar disso, não faça: devolva "action": "human" com uma resposta de espera.';
        }

        $lines[] = 'Só o prestador decide (sempre "action": "human"): '.mb_strtolower(implode('; ', AssistantSettingsRepository::ALWAYS_WITH_PROVIDER)).'.';

        return $lines;
    }

    /**
     * @param  array<string, mixed>  $service
     */
    private function describeService(array $service): string
    {
        $details = array_filter([
            ServiceRepository::priceLabel($service),
            filled($service['duration'] ?? null) ? "duração {$service['duration']}" : null,
            $service['region'] ?? null,
            $service['description'] ?? null,
            filled($service['conditions'] ?? null) ? "Condições: {$service['conditions']}" : null,
        ], fn (?string $detail): bool => filled($detail));

        return "- {$service['name']}: ".implode('; ', $details);
    }

    /**
     * @param  array<string, mixed>  $product
     */
    private function describeProduct(array $product): string
    {
        return "- {$product['name']}: ".Formatter::money((float) $product['price'])."; {$product['availability']}"
            .(filled($product['description'] ?? null) ? "; {$product['description']}" : '');
    }
}
