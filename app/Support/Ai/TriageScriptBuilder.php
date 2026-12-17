<?php

namespace App\Support\Ai;

use App\Enums\TriageFieldType;
use App\Support\IdDocument;
use App\Support\Triage\TriageFields;
use Illuminate\Support\Str;

/**
 * Monta um roteiro de ficha de triagem a partir do que o profissional falou ou escreveu do jeito dele
 * ("para ação trabalhista eu preciso do nome, CPF... se saiu há mais de 2 anos, não dá").
 *
 * O resultado é só uma proposta: o profissional confere e ajusta antes de salvar.
 */
class TriageScriptBuilder
{
    public function __construct(private AiProvider $ai) {}

    public function isEnabled(): bool
    {
        return $this->ai->isConfigured();
    }

    /**
     * Proposta de roteiro. Nulo quando não há IA, ela falhou ou não encontrou nenhuma pergunta.
     *
     * @return array{name: string, fields: list<array<string, mixed>>, accept_when: string, reject_when: string}|null
     */
    public function fromDescription(string $description, string $activity = ''): ?array
    {
        if (! $this->isEnabled() || trim($description) === '') {
            return null;
        }

        try {
            $result = $this->ai->generateJson($this->instructions($activity), trim($description), $this->schema());
        } catch (AiRequestFailed $exception) {
            report($exception);

            return null;
        }

        $fields = TriageFields::clean(is_array($result['fields'] ?? null) ? $result['fields'] : []);

        if ($fields === []) {
            return null;
        }

        return [
            'name' => Str::limit(trim((string) ($result['name'] ?? '')), 80, '') ?: 'Novos clientes',
            'fields' => $fields,
            'accept_when' => Str::limit(trim((string) ($result['accept_when'] ?? '')), 500, ''),
            'reject_when' => Str::limit(trim((string) ($result['reject_when'] ?? '')), 500, ''),
        ];
    }

    /**
     * Transcreve a fala do profissional. Nulo quando não há IA ou ela não entendeu o áudio.
     */
    public function transcribe(string $audio, string $mimeType): ?string
    {
        if (! $this->isEnabled()) {
            return null;
        }

        try {
            $text = trim($this->ai->transcribe($audio, $mimeType, 'O que você precisa saber dos clientes antes de atender e quando você não atende?'));
        } catch (AiRequestFailed $exception) {
            report($exception);

            return null;
        }

        return $text !== '' ? Str::limit($text, 1000, '') : null;
    }

    private function instructions(string $activity): string
    {
        $types = collect(TriageFieldType::cases())
            ->map(fn (TriageFieldType $type): string => "\"{$type->value}\" ({$type->label()})")
            ->implode(', ');

        return 'Você ajuda um pequeno profissional'.($activity !== '' ? " ({$activity})" : '').' a montar a ficha de triagem '
            .'que o assistente de WhatsApp dele vai preencher conversando com novos clientes. '
            .'Leia o que ele disse e devolva: "name", um nome curto para o tipo de atendimento (ex.: "Ação trabalhista", "Instalação de ar-condicionado"); '
            ."\"fields\", as informações que ele quer saber do cliente, na ordem em que fazem sentido perguntar, cada uma com \"label\" (curto, como numa ficha), \"type\" entre {$types}, "
            .'"required" (true, a não ser que ele diga que é opcional) e "options" (só para o tipo "opcoes"; senão, lista vazia); '
            .'"accept_when", quando ele atende (texto curto, ou vazio se não disse); "reject_when", quando ele não atende (texto curto, ou vazio se não disse). '
            .'Use "cpf" para o documento de identidade ('.IdDocument::label().'), "data" para datas, "sim_nao" para perguntas de sim ou não, "endereco" para endereço ou bairro e "foto" quando ele pedir foto. '
            .'Não invente perguntas nem critérios que ele não disse.';
    }

    /**
     * @return array<string, mixed>
     */
    private function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'name' => ['type' => 'string'],
                'fields' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'label' => ['type' => 'string'],
                            'type' => ['type' => 'string', 'enum' => array_column(TriageFieldType::cases(), 'value')],
                            'required' => ['type' => 'boolean'],
                            'options' => ['type' => 'array', 'items' => ['type' => 'string']],
                        ],
                        'required' => ['label', 'type', 'required', 'options'],
                    ],
                ],
                'accept_when' => ['type' => 'string'],
                'reject_when' => ['type' => 'string'],
            ],
            'required' => ['name', 'fields', 'accept_when', 'reject_when'],
        ];
    }
}
