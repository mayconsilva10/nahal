<?php

namespace App\Support\Clients;

use App\Models\Contact;
use App\Support\Demo\ClientRepository;
use Illuminate\Support\Str;

/**
 * Dados do cliente que o assistente aprende nas conversas reais (§7.3, §7.8).
 *
 * Preenche sozinho só campos vazios, com algo que o cliente disse claramente, e guarda a frase dele
 * (assistant_filled: {campo: {evidence, at}}). Todo o resto fica para o prestador decidir
 * (assistant_suggestions): dado diferente do que já está salvo, endereço novo, nome, mudança de situação
 * e qualquer coisa que a IA marcou como incerta. Nunca apaga nem troca o que o prestador cadastrou.
 *
 * Sugestão: {id, type: name|email|interest|address|status, value (texto; no endereço {address, neighborhood, city}),
 * evidence, at, dismissed}. Sugestão descartada não volta com o mesmo valor.
 */
class ClientDetailsRecorder
{
    public const SIMPLE_FIELDS = ['email', 'interest'];

    private const EVIDENCE_LIMIT = 200;

    /**
     * Instruções acrescentadas ao assistente das conversas.
     */
    public const INSTRUCTIONS = 'Cadastro do cliente: preencha "client_details" só com o que o CLIENTE disse claramente nas mensagens dele sobre ele mesmo; '
        .'nunca use o que o prestador ou o assistente escreveram e nunca deduza nem complete por conta própria. '
        .'"name": o nome que o cliente disse ser o dele (ex.: "sou a Maria Souza", "meu nome é João"), não o de outra pessoa. '
        .'"email": o e-mail que ele informou. '
        .'"address": o endereço onde mora ou onde o serviço vai ser feito; rua e número em "street", bairro em "neighborhood" e cidade em "city" '
        .'(com a sigla do estado se ele disse, ex.: "Campinas - SP"). '
        .'"interest": o serviço que ele procura, em poucas palavras, com o nome do serviço cadastrado quando combinar. '
        .'"wants_quote": true se ele pediu preço ou orçamento. '
        .'Deixe texto vazio em tudo que ele não disse e no que já está igual em "Cadastro do cliente". '
        .'Em "evidence", copie a frase do cliente de onde tirou a informação. '
        .'Use "certain": false quando houver dúvida (endereço sem número ou incompleto, pode ser de outra pessoa, ele disse "talvez" ou se corrigiu).';

    /**
     * Esquema de "client_details" na resposta da IA.
     *
     * @return array<string, mixed>
     */
    public function schema(): array
    {
        $fact = [
            'type' => 'object',
            'properties' => ['value' => ['type' => 'string'], 'evidence' => ['type' => 'string'], 'certain' => ['type' => 'boolean']],
            'required' => ['value', 'evidence', 'certain'],
        ];

        return [
            'type' => 'object',
            'properties' => [
                'name' => $fact,
                'email' => $fact,
                'interest' => $fact,
                'address' => [
                    'type' => 'object',
                    'properties' => [
                        'street' => ['type' => 'string'],
                        'neighborhood' => ['type' => 'string'],
                        'city' => ['type' => 'string'],
                        'evidence' => ['type' => 'string'],
                        'certain' => ['type' => 'boolean'],
                    ],
                    'required' => ['street', 'neighborhood', 'city', 'evidence', 'certain'],
                ],
                'wants_quote' => [
                    'type' => 'object',
                    'properties' => ['value' => ['type' => 'boolean'], 'evidence' => ['type' => 'string']],
                    'required' => ['value', 'evidence'],
                ],
            ],
            'required' => ['name', 'email', 'interest', 'address', 'wants_quote'],
        ];
    }

    /**
     * Cadastro atual do cliente como aparece no contexto da IA.
     */
    public function describe(Contact $contact): string
    {
        $otherAddresses = collect($contact->other_addresses ?? [])
            ->map(fn (array $place): string => ClientRepository::fullAddress($place))
            ->filter()
            ->implode('; ');

        return implode("\n", [
            '## Cadastro do cliente',
            'Nome: '.($contact->name ?? 'ainda não salvo (nome no WhatsApp: '.($contact->profile_name ?? 'nenhum').')'),
            'E-mail: '.($contact->email ?? 'não informado'),
            'Endereço: '.(ClientRepository::fullAddress($contact->only(['address', 'neighborhood', 'city'])) ?: 'não informado'),
            'Outros endereços: '.($otherAddresses ?: 'nenhum'),
            'Serviço ou interesse: '.($contact->interest ?? 'não informado'),
            'Situação: '.$contact->status,
        ]);
    }

    /**
     * Aplica o que a IA leu na conversa: preenche os campos vazios e guarda o resto como sugestão.
     *
     * @param  array<string, mixed>  $details
     */
    public function record(Contact $contact, array $details): void
    {
        $contact->refresh();
        $filled = $contact->assistant_filled ?? [];
        $suggestions = $contact->assistant_suggestions ?? [];
        $attributes = [];

        $name = $this->fact($details['name'] ?? null);

        if ($name !== null && ($contact->name === null || ! self::same($contact->name, $name['value']))) {
            $suggestions = $this->suggest($suggestions, 'name', Str::limit($name['value'], 120, ''), $name['evidence']);
        }

        foreach (self::SIMPLE_FIELDS as $field) {
            $fact = $this->fact($details[$field] ?? null);

            if ($fact === null || ($field === 'email' && filter_var($fact['value'], FILTER_VALIDATE_EMAIL) === false)) {
                continue;
            }

            $value = $field === 'email' ? mb_strtolower($fact['value']) : Str::limit($fact['value'], 120, '');

            if (blank($contact->{$field}) && $fact['certain']) {
                $attributes[$field] = $value;
                $filled[$field] = $this->mark($fact['evidence']);
            } elseif (blank($contact->{$field}) || ! self::same($contact->{$field}, $value)) {
                $suggestions = $this->suggest($suggestions, $field, $value, $fact['evidence']);
            }
        }

        [$attributes, $filled, $suggestions] = $this->recordAddress($contact, $details['address'] ?? null, $attributes, $filled, $suggestions);

        $wantsQuote = $details['wants_quote'] ?? null;

        if (is_array($wantsQuote) && ($wantsQuote['value'] ?? false) === true && $contact->status === 'Novo contato') {
            $suggestions = $this->suggest($suggestions, 'status', 'Em negociação', (string) ($wantsQuote['evidence'] ?? ''));
        }

        $contact->update([...$attributes, 'assistant_filled' => $filled ?: null, 'assistant_suggestions' => $suggestions ?: null]);
    }

    /**
     * Nome sugerido pelo assistente que o prestador ainda não decidiu, se houver.
     */
    public static function pendingName(Contact $contact): ?string
    {
        $suggestion = collect($contact->assistant_suggestions ?? [])
            ->first(fn (array $item): bool => $item['type'] === 'name' && ! ($item['dismissed'] ?? false));

        return $suggestion['value'] ?? null;
    }

    /**
     * Compara ignorando maiúsculas, acentos, pontuação e espaços.
     */
    public static function same(?string $first, ?string $second): bool
    {
        $normalize = fn (?string $value): string => (string) preg_replace('/[^a-z0-9]/', '', Str::lower(Str::ascii((string) $value)));

        return $normalize($first) === $normalize($second);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  array<string, mixed>  $filled
     * @param  list<array<string, mixed>>  $suggestions
     * @return array{0: array<string, mixed>, 1: array<string, mixed>, 2: list<array<string, mixed>>}
     */
    private function recordAddress(Contact $contact, mixed $address, array $attributes, array $filled, array $suggestions): array
    {
        if (! is_array($address) || trim((string) ($address['street'] ?? '')) === '') {
            return [$attributes, $filled, $suggestions];
        }

        $place = [
            'address' => Str::limit(trim((string) $address['street']), 150, ''),
            'neighborhood' => Str::limit(trim((string) ($address['neighborhood'] ?? '')), 100, '') ?: null,
            'city' => Str::limit(trim((string) ($address['city'] ?? '')), 100, '') ?: null,
        ];
        $evidence = (string) ($address['evidence'] ?? '');
        $certain = ($address['certain'] ?? false) === true;
        $isMainAddress = self::same($contact->address, $place['address']);

        // Endereço já conhecido (principal ou outro): só completa bairro e cidade que faltam no principal.
        if ($isMainAddress || collect($contact->other_addresses ?? [])->contains(fn (array $other): bool => self::same($other['address'] ?? '', $place['address']))) {
            if ($isMainAddress && $certain) {
                foreach (['neighborhood', 'city'] as $field) {
                    if (blank($contact->{$field}) && $place[$field] !== null) {
                        $attributes[$field] = $place[$field];
                        $filled[$field] = $this->mark($evidence);
                    }
                }
            }

            return [$attributes, $filled, $suggestions];
        }

        if (blank($contact->address) && $certain) {
            $attributes['address'] = $place['address'];
            $filled['address'] = $this->mark($evidence);

            foreach (['neighborhood', 'city'] as $field) {
                if (blank($contact->{$field}) && $place[$field] !== null) {
                    $attributes[$field] = $place[$field];
                    $filled[$field] = $this->mark($evidence);
                }
            }

            return [$attributes, $filled, $suggestions];
        }

        return [$attributes, $filled, $this->suggest($suggestions, 'address', $place, $evidence)];
    }

    /**
     * Fato com valor preenchido, ou nulo.
     *
     * @return array{value: string, evidence: string, certain: bool}|null
     */
    private function fact(mixed $fact): ?array
    {
        if (! is_array($fact) || trim((string) ($fact['value'] ?? '')) === '') {
            return null;
        }

        return [
            'value' => trim((string) $fact['value']),
            'evidence' => (string) ($fact['evidence'] ?? ''),
            'certain' => ($fact['certain'] ?? false) === true,
        ];
    }

    /**
     * Acrescenta a sugestão, trocando uma ainda pendente do mesmo tipo. Não repete uma já descartada com o mesmo valor.
     *
     * @param  list<array<string, mixed>>  $suggestions
     * @param  string|array<string, ?string>  $value
     * @return list<array<string, mixed>>
     */
    private function suggest(array $suggestions, string $type, string|array $value, string $evidence): array
    {
        $key = is_array($value) ? ClientRepository::fullAddress($value) : $value;

        $alreadyKnown = collect($suggestions)->contains(fn (array $item): bool => $item['type'] === $type
            && self::same(is_array($item['value']) ? ClientRepository::fullAddress($item['value']) : $item['value'], $key));

        if ($alreadyKnown) {
            return $suggestions;
        }

        return collect($suggestions)
            ->reject(fn (array $item): bool => $item['type'] === $type && ! ($item['dismissed'] ?? false))
            ->push([
                'id' => (string) Str::uuid(),
                'type' => $type,
                'value' => $value,
                'evidence' => Str::limit(trim($evidence), self::EVIDENCE_LIMIT),
                'at' => now()->toIso8601String(),
                'dismissed' => false,
            ])
            ->values()
            ->all();
    }

    /**
     * @return array{evidence: string, at: string}
     */
    private function mark(string $evidence): array
    {
        return ['evidence' => Str::limit(trim($evidence), self::EVIDENCE_LIMIT), 'at' => now()->toIso8601String()];
    }
}
