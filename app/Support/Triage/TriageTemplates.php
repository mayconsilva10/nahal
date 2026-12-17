<?php

namespace App\Support\Triage;

use App\Enums\TriageFieldType;
use App\Support\IdDocument;

/**
 * Modelos prontos de ficha de triagem por profissão, para o profissional não começar do zero.
 * São sugeridos primeiro os que combinam com a atividade cadastrada.
 */
class TriageTemplates
{
    /**
     * @var array<string, array{name: string, profession: string, keywords: list<string>, fields: list<array{label: string, type: string, required: bool, options?: list<string>}>, accept_when: string, reject_when: string}>
     */
    private const TEMPLATES = [
        'ar-condicionado' => [
            'name' => 'Instalação de ar-condicionado',
            'profession' => 'Ar-condicionado',
            'keywords' => ['ar-condicionado', 'ar condicionado', 'climatização', 'refrigeração', 'split', 'aire acondicionado', 'climatización', 'refrigeración'],
            'fields' => [
                ['label' => 'Nome', 'type' => 'texto', 'required' => true],
                ['label' => 'Endereço com bairro', 'type' => 'endereco', 'required' => true],
                ['label' => 'Potência do aparelho (BTUs)', 'type' => 'numero', 'required' => true],
                ['label' => 'Andar do imóvel', 'type' => 'numero', 'required' => false],
                ['label' => 'Já tem ponto elétrico?', 'type' => 'sim_nao', 'required' => true],
                ['label' => 'Foto do local', 'type' => 'foto', 'required' => false],
            ],
            'accept_when' => 'Endereço dentro da região que eu atendo.',
            'reject_when' => 'Aparelho acima de 30.000 BTUs.',
        ],
        'eletricista' => [
            'name' => 'Serviço elétrico',
            'profession' => 'Eletricista',
            'keywords' => ['eletricista', 'elétric', 'eletric', 'electricista', 'eléctric', 'electric'],
            'fields' => [
                ['label' => 'Nome', 'type' => 'texto', 'required' => true],
                ['label' => 'Endereço com bairro', 'type' => 'endereco', 'required' => true],
                ['label' => 'O que aconteceu', 'type' => 'texto', 'required' => true],
                ['label' => 'É urgente?', 'type' => 'sim_nao', 'required' => true],
                ['label' => 'Foto do problema', 'type' => 'foto', 'required' => false],
            ],
            'accept_when' => 'Serviço em casa ou comércio pequeno, dentro da minha região.',
            'reject_when' => 'Obra grande ou instalação completa de prédio.',
        ],
        'limpeza' => [
            'name' => 'Limpeza de imóvel',
            'profession' => 'Limpeza',
            'keywords' => ['limpeza', 'diarista', 'faxina', 'limpieza'],
            'fields' => [
                ['label' => 'Nome', 'type' => 'texto', 'required' => true],
                ['label' => 'Bairro', 'type' => 'endereco', 'required' => true],
                ['label' => 'Tipo de imóvel', 'type' => 'opcoes', 'required' => true, 'options' => ['Casa', 'Apartamento', 'Comercial']],
                ['label' => 'Tamanho aproximado (m²)', 'type' => 'numero', 'required' => true],
                ['label' => 'Dia desejado', 'type' => 'data', 'required' => true],
                ['label' => 'Tem animais?', 'type' => 'sim_nao', 'required' => false],
            ],
            'accept_when' => 'Bairro na minha rota.',
            'reject_when' => 'Imóvel com mais de 200 m².',
        ],
        'pintura' => [
            'name' => 'Pintura',
            'profession' => 'Pintor',
            'keywords' => ['pintor', 'pintura'],
            'fields' => [
                ['label' => 'Nome', 'type' => 'texto', 'required' => true],
                ['label' => 'Endereço com bairro', 'type' => 'endereco', 'required' => true],
                ['label' => 'Pintura interna ou externa', 'type' => 'opcoes', 'required' => true, 'options' => ['Interna', 'Externa', 'As duas']],
                ['label' => 'Cômodos ou área a pintar', 'type' => 'texto', 'required' => true],
                ['label' => 'Foto das paredes', 'type' => 'foto', 'required' => false],
            ],
            'accept_when' => 'Casa ou apartamento na minha região.',
            'reject_when' => 'Fachada com mais de 2 andares.',
        ],
        'trabalhista' => [
            'name' => 'Ação trabalhista',
            'profession' => 'Advocacia',
            'keywords' => ['advoga', 'advocacia', 'jurídic', 'juridic', 'direito', 'trabalhista', 'abogad', 'derecho', 'laboral'],
            'fields' => [
                ['label' => 'Nome completo', 'type' => 'texto', 'required' => true],
                ['label' => 'CPF', 'type' => 'cpf', 'required' => true],
                ['label' => 'Nome da empresa', 'type' => 'texto', 'required' => true],
                ['label' => 'Data em que saiu da empresa', 'type' => 'data', 'required' => true],
                ['label' => 'Tinha carteira assinada?', 'type' => 'sim_nao', 'required' => true],
                ['label' => 'Como foi a saída', 'type' => 'opcoes', 'required' => true, 'options' => ['Pedi demissão', 'Fui demitido', 'Acordo', 'Ainda trabalho lá']],
            ],
            'accept_when' => 'Saiu da empresa há menos de 2 anos.',
            'reject_when' => 'Saiu da empresa há mais de 2 anos.',
        ],
        'previdenciario' => [
            'name' => 'Aposentadoria e INSS',
            'profession' => 'Advocacia',
            'keywords' => ['advoga', 'advocacia', 'jurídic', 'juridic', 'previdenci', 'inss', 'aposentadoria', 'abogad', 'jubilación', 'pensión'],
            'fields' => [
                ['label' => 'Nome completo', 'type' => 'texto', 'required' => true],
                ['label' => 'CPF', 'type' => 'cpf', 'required' => true],
                ['label' => 'Data de nascimento', 'type' => 'data', 'required' => true],
                ['label' => 'Quanto tempo contribuiu para o INSS', 'type' => 'texto', 'required' => true],
                ['label' => 'Já fez o pedido no INSS?', 'type' => 'sim_nao', 'required' => true],
            ],
            'accept_when' => 'Já tem a idade ou o tempo de contribuição perto do exigido.',
            'reject_when' => 'Nunca contribuiu para o INSS.',
        ],
    ];

    /**
     * Modelos com as perguntas já limpas e no idioma da tela, os que combinam com a atividade primeiro.
     *
     * @return array<string, array{name: string, profession: string, fields: list<array<string, mixed>>, accept_when: string, reject_when: string, suggested: bool}>
     */
    public static function all(?string $activity = null): array
    {
        $activity = mb_strtolower((string) $activity);
        $templates = [];

        foreach (self::TEMPLATES as $key => $template) {
            $suggested = $activity !== '' && collect($template['keywords'])->contains(fn (string $keyword): bool => str_contains($activity, $keyword));

            $fields = array_map(fn (array $field): array => [
                ...$field,
                'label' => $field['type'] === TriageFieldType::Cpf->value ? IdDocument::label() : __($field['label']),
                'options' => array_map(fn (string $option): string => __($option), $field['options'] ?? []),
            ], $template['fields']);

            $templates[$key] = [
                'name' => __($template['name']),
                'profession' => __($template['profession']),
                'fields' => TriageFields::clean($fields),
                'accept_when' => __($template['accept_when']),
                'reject_when' => __($template['reject_when']),
                'suggested' => $suggested,
            ];
        }

        uasort($templates, fn (array $first, array $second): int => $second['suggested'] <=> $first['suggested']);

        return $templates;
    }

    /**
     * @return array{name: string, profession: string, fields: list<array<string, mixed>>, accept_when: string, reject_when: string, suggested: bool}|null
     */
    public static function find(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }
}
