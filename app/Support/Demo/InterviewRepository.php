<?php

namespace App\Support\Demo;

use Illuminate\Support\Str;

/**
 * Andamento da entrevista por voz e perfil estruturado gerado a partir dela (§8.6).
 *
 * As respostas ficam guardadas (sessão na demonstração, banco no modo real) para que a entrevista possa ser interrompida e retomada.
 */
class InterviewRepository
{
    private const STORE_KEY = 'interview';

    public const ORIGIN_VOICE = 'voice';

    public const ORIGIN_TEXT = 'text';

    public const ORIGIN_SKIPPED = 'skipped';

    /**
     * Rótulos de origem de cada informação.
     */
    public const ORIGINS = [
        'signup' => 'Cadastro',
        self::ORIGIN_VOICE => 'Entrevista por voz',
        self::ORIGIN_TEXT => 'Entrevista por texto',
        self::ORIGIN_SKIPPED => 'Pergunta pulada',
    ];

    public function __construct(
        protected DemoStore $store,
        protected BusinessRepository $business,
        protected InterviewScript $script,
    ) {}

    /**
     * Estado completo: andamento da entrevista, guia de atendimento, regras extras ensinadas fora do roteiro
     * e exemplos de resposta já gerados para cada assunto (guardados junto com o resumo que os originou).
     *
     * @return array{question: ?string, answers: array<string, array{answer: string, summary: string, status: string, reply: string, origin: string}>, completed: bool, guide: ?array{instructions: list<string>, example: string, source: string}, extras: list<array{id: string, text: string, origin: string}>, examples: array<string, array{summary: string, client: string, reply: string, version?: int}>}
     */
    public function state(): array
    {
        return array_merge(
            ['question' => null, 'answers' => [], 'completed' => false, 'guide' => null, 'extras' => [], 'examples' => []],
            $this->storedState(),
        );
    }

    /**
     * Indica se há uma entrevista começada e ainda não concluída.
     */
    public function hasProgress(): bool
    {
        $state = $this->state();

        return ! $state['completed'] && $state['answers'] !== [];
    }

    /**
     * Guarda o andamento (pergunta atual e respostas).
     *
     * Depois de concluída, a entrevista continua concluída e o guia de atendimento é mantido: corrigir ou
     * completar um item não pode tirar o assistente do ar enquanto ele atende clientes.
     *
     * @param  array<string, array{answer: string, summary: string, status: string, reply: string, origin: string}>  $answers
     */
    public function save(?string $question, array $answers): void
    {
        $this->storeState(array_merge($this->state(), [
            'question' => $question,
            'answers' => $answers,
        ]));
    }

    /**
     * Só é possível recomeçar do zero enquanto a entrevista não foi concluída; depois disso o perfil
     * já orienta o atendimento e só pode ser corrigido item a item.
     */
    public function canRestart(): bool
    {
        return ! $this->state()['completed'];
    }

    /**
     * Conclui a entrevista: grava o perfil confirmado, o guia de atendimento e atualiza o conhecimento da IA.
     *
     * @param  array<string, array{answer: string, summary: string, status: string, reply: string, origin: string}>  $answers
     * @param  array{instructions: list<string>, example: string, source: string}|null  $guide
     */
    public function complete(array $answers, ?array $guide = null): void
    {
        $this->storeState(array_merge($this->state(), [
            'question' => null,
            'answers' => $answers,
            'completed' => true,
            'guide' => $guide,
        ]));

        $changes = ['knowledge_progress' => $this->knowledgeProgress($answers)];

        if (($answers['services']['status'] ?? null) === InterviewScript::STATUS_CONFIRMED) {
            $changes['services_summary'] = $answers['services']['summary'];
        }

        $this->business->update($changes);
    }

    /**
     * Regras ensinadas fora do roteiro de perguntas (ex.: "não trabalho em feriado").
     *
     * @return list<array{id: string, text: string, origin: string}>
     */
    public function extras(): array
    {
        return $this->state()['extras'];
    }

    public function addExtra(string $text, string $origin): void
    {
        $state = $this->state();
        $state['extras'][] = ['id' => (string) Str::uuid(), 'text' => trim($text), 'origin' => $origin];

        $this->storeState($state);
    }

    public function removeExtra(string $id): void
    {
        $state = $this->state();
        $state['extras'] = array_values(array_filter($state['extras'], fn (array $extra): bool => $extra['id'] !== $id));

        $this->storeState($state);
    }

    /**
     * Guarda exemplos de resposta por assunto (substitui os do mesmo assunto, mantém os demais).
     *
     * @param  array<string, array{summary: string, client: string, reply: string, version?: int}>  $examples
     */
    public function saveExamples(array $examples): void
    {
        $state = $this->state();
        $state['examples'] = array_merge($state['examples'], $examples);

        $this->storeState($state);
    }

    /**
     * Perguntas reescritas para o ramo do negócio, com a base (ramo e serviços) em que foram geradas.
     *
     * @return array{basis: string, questions: array<string, array{question: string, hint: string, title?: string}>}
     */
    public function adaptedQuestions(): array
    {
        return array_merge(['basis' => '', 'questions' => []], $this->state()['adapted'] ?? []);
    }

    /**
     * @param  array<string, array{question: string, hint: string, title?: string}>  $questions
     */
    public function saveAdaptedQuestions(string $basis, array $questions): void
    {
        $state = $this->state();
        $state['adapted'] = ['basis' => $basis, 'questions' => $questions];

        $this->storeState($state);
    }

    /**
     * Descarta as respostas para recomeçar.
     */
    public function reset(): void
    {
        if (! $this->canRestart()) {
            return;
        }

        $this->storeState(null);
    }

    /**
     * Andamento gravado (vazio quando a entrevista não começou).
     *
     * @return array<string, mixed>
     */
    protected function storedState(): array
    {
        return $this->store->value(self::STORE_KEY);
    }

    /**
     * Grava o andamento; nulo descarta.
     *
     * @param  array<string, mixed>|null  $state
     */
    protected function storeState(?array $state): void
    {
        if ($state === null) {
            $this->store->reset(self::STORE_KEY);

            return;
        }

        $this->store->putValue(self::STORE_KEY, $state);
    }

    /**
     * Perfil estruturado agrupado por seção, com situação e origem de cada informação.
     *
     * @param  array<string, array{answer: string, summary: string, status: string, reply: string, origin: string}>  $answers
     * @return list<array{title: string, items: list<array{id: string, label: string, value: string, status: string, origin: string}>}>
     */
    public function profileSections(array $answers): array
    {
        $profile = $this->business->profile();
        $items = array_fill_keys(array_keys($this->script->sections()), []);

        $items['work'][] = [
            'id' => 'identity',
            'label' => __('Nome e atividade'),
            'value' => $profile['business_name'].' · '.$profile['activity'],
            'status' => InterviewScript::STATUS_CONFIRMED,
            'origin' => __(self::ORIGINS['signup']),
        ];

        foreach ($this->script->questions() as $id => $question) {
            if (! $this->script->shouldAsk($id, $answers)) {
                continue;
            }

            $answer = $answers[$id] ?? null;
            $isConfirmed = $answer !== null && $answer['status'] === InterviewScript::STATUS_CONFIRMED;

            $items[$question['section']][] = [
                'id' => $id,
                'label' => $question['label'],
                'value' => $isConfirmed ? $answer['summary'] : __('Falta responder'),
                'status' => $isConfirmed ? InterviewScript::STATUS_CONFIRMED : InterviewScript::STATUS_PENDING,
                'origin' => $answer !== null ? __(self::ORIGINS[$answer['origin']]) : __('Ainda não perguntado'),
            ];
        }

        $sections = [];

        foreach ($this->script->sections() as $key => $title) {
            $sections[] = ['title' => $title, 'items' => $items[$key]];
        }

        return $sections;
    }

    /**
     * Percentual de informações confirmadas no perfil.
     *
     * @param  array<string, array{answer: string, summary: string, status: string, reply: string, origin: string}>  $answers
     */
    public function knowledgeProgress(array $answers): int
    {
        $counts = $this->counts($answers);
        $total = $counts['confirmed'] + $counts['pending'];

        return $total > 0 ? (int) round($counts['confirmed'] / $total * 100) : 0;
    }

    /**
     * Quantidade de informações confirmadas e pendentes (inclui nome e atividade do cadastro).
     *
     * @param  array<string, array{answer: string, summary: string, status: string, reply: string, origin: string}>  $answers
     * @return array{confirmed: int, pending: int}
     */
    public function counts(array $answers): array
    {
        $counts = ['confirmed' => 0, 'pending' => 0];

        foreach ($this->profileSections($answers) as $section) {
            foreach ($section['items'] as $item) {
                $counts[$item['status'] === InterviewScript::STATUS_CONFIRMED ? 'confirmed' : 'pending']++;
            }
        }

        return $counts;
    }
}
