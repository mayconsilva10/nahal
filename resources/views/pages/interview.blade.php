<?php

use App\Support\Ai\InterviewAssistant;
use App\Support\Demo\InterviewRepository;
use App\Support\Demo\InterviewScript;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Entrevista inteligente por voz (§8): uma pergunta por vez, gravação simulada, revisão da transcrição,
 * confirmação do entendido e resumo final do perfil com itens confirmados e pendentes.
 *
 * Com um provedor de IA configurado (services.ai), a fala gravada é transcrita e as respostas são entendidas
 * pela IA, que ao final monta o guia de como atender os clientes. Sem IA, transcrição e interpretação são simuladas.
 * Para demonstrar os estados de erro: ?simular=microfone-negado, ?simular=falha ou ?simular=voz (sem pedir o microfone).
 */
new #[Layout('layouts::guest', ['logo' => false])] #[Title('Entrevista')] class extends Component
{
    public const SIMULATIONS = ['voz', 'microfone-negado', 'falha'];

    /**
     * Fase da tela: intro, question, review, answer, paused, summary, done.
     */
    public string $phase = 'intro';

    public ?string $questionId = null;

    /**
     * Estado do microfone: idle, recording, processing.
     */
    public string $micState = 'idle';

    /**
     * Forma de responder: voice ou text.
     */
    public string $inputMode = 'voice';

    /**
     * Erro do microfone: denied (permissão negada) ou failed (falha na gravação).
     */
    public ?string $micError = null;

    public string $transcript = '';

    public string $typedAnswer = '';

    /**
     * @var array<string, array{answer: string, summary: string, status: string, reply: string, origin: string}>
     */
    public array $answers = [];

    public bool $returnToSummary = false;

    /**
     * Alteração de um item já ensinado: correct (reescrever) ou complement (acrescentar). Nulo numa resposta nova.
     */
    public ?string $editMode = null;

    public string $editText = '';

    /**
     * Contradição encontrada entre o que o prestador quer ensinar e uma regra já confirmada.
     *
     * @var array{question_id: string, mode: string, new: bool, text: string, origin: string, message: string, rules: list<array{id: string, label: string, summary: string}>, prevail: array<string, string>, exception: array<string, string>}|null
     */
    public ?array $conflict = null;

    /**
     * Guia de atendimento gerado ao salvar o perfil.
     *
     * @var array{instructions: list<string>, example: string, source: string}|null
     */
    public ?array $guide = null;

    /**
     * Tamanho máximo do áudio enviado (base64), cerca de 2 minutos de fala.
     */
    private const MAX_AUDIO_LENGTH = 6_000_000;

    public ?string $simulate = null;

    public function mount(InterviewRepository $interviews): void
    {
        $state = $interviews->state();
        $this->answers = $state['answers'];
        $this->questionId = $state['question'];
        $this->guide = $state['guide'];

        if ($state['completed']) {
            $this->phase = 'done';
        } elseif ($interviews->hasProgress()) {
            $this->phase = 'paused';
        }

        $simulate = request()->query('simular');
        $this->simulate = in_array($simulate, self::SIMULATIONS, true) ? $simulate : null;
    }

    /**
     * @return array<string, array{topic: string, section: string, label: string, question: string, hint: string, sample: string, sample_summary: string, reply: string}>
     */
    #[Computed]
    public function questions(): array
    {
        return app(InterviewScript::class)->questions();
    }

    /**
     * @return list<string>
     */
    #[Computed]
    public function planned(): array
    {
        return app(InterviewScript::class)->plannedQuestions($this->answers);
    }

    /**
     * @return array{topic: string, section: string, label: string, question: string, hint: string, sample: string, sample_summary: string, reply: string}|null
     */
    #[Computed]
    public function question(): ?array
    {
        return $this->questionId !== null ? ($this->questions[$this->questionId] ?? null) : null;
    }

    #[Computed]
    public function position(): int
    {
        $index = array_search($this->questionId, $this->planned, true);

        return $index === false ? 0 : $index + 1;
    }

    #[Computed]
    public function answeredCount(): int
    {
        return count(array_intersect($this->planned, array_keys($this->answers)));
    }

    /**
     * @return list<array{title: string, items: list<array{id: string, label: string, value: string, status: string, origin: string}>}>
     */
    #[Computed]
    public function profileSections(): array
    {
        return app(InterviewRepository::class)->profileSections($this->answers);
    }

    /**
     * @return array{confirmed: int, pending: int}
     */
    #[Computed]
    public function counts(): array
    {
        return app(InterviewRepository::class)->counts($this->answers);
    }

    #[Computed]
    public function knowledgeProgress(): int
    {
        return app(InterviewRepository::class)->knowledgeProgress($this->answers);
    }

    /**
     * A fala é gravada de verdade e transcrita pela IA (fora das simulações de demonstração).
     */
    #[Computed]
    public function usesRealVoice(): bool
    {
        return $this->simulate === null && app(InterviewAssistant::class)->isEnabled();
    }

    #[Computed]
    public function aiName(): ?string
    {
        $assistant = app(InterviewAssistant::class);

        return $assistant->isEnabled() ? $assistant->providerName() : null;
    }

    #[Computed]
    public function opening(): string
    {
        return app(InterviewScript::class)->opening();
    }

    /**
     * Começa pela primeira pergunta ainda não respondida.
     */
    public function start(string $mode = 'voice'): void
    {
        $this->inputMode = $mode === 'text' ? 'text' : 'voice';
        $this->goToNextQuestion();
    }

    public function startRecording(): void
    {
        $this->micError = null;
        $this->micState = 'recording';
    }

    public function stopRecording(): void
    {
        $this->micState = 'processing';
    }

    /**
     * Transcrição simulada da fala gravada.
     */
    public function transcribe(InterviewScript $script): void
    {
        if ($this->questionId === null) {
            return;
        }

        $this->micState = 'idle';

        if ($this->simulate === 'falha') {
            $this->simulate = null;
            $this->micError = 'failed';

            return;
        }

        $this->transcript = $script->transcriptionFor($this->questionId);
        $this->resetValidation();
        $this->phase = 'review';
    }

    /**
     * Transcrição real da fala gravada no navegador (áudio em base64).
     */
    public function receiveAudio(string $audio, string $mimeType, InterviewAssistant $assistant): void
    {
        if ($this->questionId === null) {
            return;
        }

        $this->micState = 'idle';
        $binary = strlen($audio) <= self::MAX_AUDIO_LENGTH ? base64_decode($audio, true) : false;

        if ($binary === false || $binary === '' || ! str_starts_with($mimeType, 'audio/')) {
            $this->micError = 'failed';

            return;
        }

        $text = $assistant->transcribe($binary, $mimeType, $this->questionId, $this->question['question'] ?? null);

        if ($text === null) {
            $this->micError = 'failed';

            return;
        }

        $this->transcript = $text;
        $this->resetValidation();
        $this->phase = 'review';
    }

    public function microphoneDenied(): void
    {
        $this->micState = 'idle';
        $this->micError = 'denied';
    }

    public function recordingFailed(): void
    {
        $this->micState = 'idle';
        $this->micError = 'failed';
    }

    public function dismissError(): void
    {
        $this->micError = null;
    }

    public function useTyping(): void
    {
        $this->micState = 'idle';
        $this->micError = null;
        $this->inputMode = 'text';

        if ($this->editMode !== null) {
            $this->phase = 'edit';
        }
    }

    public function useVoice(): void
    {
        $this->resetValidation();
        $this->inputMode = 'voice';
    }

    public function recordAgain(): void
    {
        $this->resetValidation();
        $this->transcript = '';
        $this->micState = 'idle';
        $this->inputMode = 'voice';
        $this->phase = 'question';
    }

    /**
     * Envia a transcrição revisada (e talvez corrigida) pelo prestador.
     */
    public function submitTranscript(InterviewAssistant $assistant, InterviewRepository $interviews): void
    {
        $this->validate(
            ['transcript' => ['required', 'string', 'min:2', 'max:500']],
            ['transcript.required' => __('Escreva sua resposta ou grave de novo.')],
            ['transcript' => __('resposta')],
        );

        $this->processAnswer($this->transcript, InterviewRepository::ORIGIN_VOICE, $assistant, $interviews);
    }

    /**
     * Envia a resposta digitada (alternativa ao microfone).
     */
    public function submitTyped(InterviewAssistant $assistant, InterviewRepository $interviews): void
    {
        $this->validate(
            ['typedAnswer' => ['required', 'string', 'min:2', 'max:500']],
            ['typedAnswer.required' => __('Escreva sua resposta para continuar. Se preferir, pule a pergunta.')],
            ['typedAnswer' => __('resposta')],
        );

        $this->processAnswer($this->typedAnswer, InterviewRepository::ORIGIN_TEXT, $assistant, $interviews);
    }

    /**
     * Envia a correção ou o complemento escrito na tela de edição.
     */
    public function submitEdit(InterviewAssistant $assistant, InterviewRepository $interviews): void
    {
        $this->validate(
            ['editText' => ['required', 'string', 'min:2', 'max:500']],
            ['editText.required' => $this->editMode === InterviewAssistant::MODE_COMPLEMENT ? __('Escreva o que você quer acrescentar.') : __('Escreva como deve ficar.')],
            ['editText' => __('texto')],
        );

        $this->processAnswer($this->editText, InterviewRepository::ORIGIN_TEXT, $assistant, $interviews);
    }

    /**
     * Na edição, troca o texto pela gravação de voz (a fala passa pela mesma conferência).
     */
    public function speakEdit(): void
    {
        $this->resetValidation();
        $this->inputMode = 'voice';
        $this->micState = 'idle';
        $this->micError = null;
        $this->phase = 'question';
    }

    /**
     * Desiste da alteração e volta para onde estava.
     */
    public function cancelEdit(): void
    {
        $this->editMode = null;
        $this->editText = '';
        $this->conflict = null;
        $this->resetValidation();

        if ($this->returnToSummary) {
            $this->returnToSummary = false;
            $this->phase = 'summary';

            return;
        }

        // Resposta nova que ainda não foi gravada (ex.: o complemento em conflito): volta para a pergunta.
        $this->phase = isset($this->answers[$this->questionId]) ? 'answer' : 'question';
    }

    /**
     * A partir do resumo, acrescenta algo ao que já foi ensinado.
     */
    public function complement(string $questionId): void
    {
        if (($this->answers[$questionId]['status'] ?? null) !== InterviewScript::STATUS_CONFIRMED) {
            return;
        }

        $this->questionId = $questionId;
        $this->returnToSummary = true;
        $this->startEdit(InterviewAssistant::MODE_COMPLEMENT);
    }

    /**
     * Decide o que fazer com a contradição: vale o novo, abre exceção, mantém como estava ou reescreve.
     */
    public function resolveConflict(string $choice, InterviewRepository $interviews): void
    {
        if ($this->conflict === null) {
            return;
        }

        if ($choice === 'rewrite') {
            $this->editMode = $this->conflict['mode'];
            $this->editText = $this->conflict['text'];
            $this->conflict = null;
            $this->phase = 'edit';

            return;
        }

        $summaries = match ($choice) {
            'prevail' => $this->conflict['prevail'],
            'exception' => $this->conflict['exception'],
            default => [],
        };

        if ($summaries === []) {
            $this->cancelEdit();

            return;
        }

        $current = $this->conflict['question_id'];
        $updated = [];

        foreach ($summaries as $id => $summary) {
            $isCurrent = $id === $current;

            $this->answers[$id] = [
                'answer' => $isCurrent ? $this->composeAnswer($this->conflict['mode'], $this->conflict['text']) : $summary,
                'summary' => $summary,
                'status' => InterviewScript::STATUS_CONFIRMED,
                'reply' => '',
                'origin' => $isCurrent ? $this->conflict['origin'] : ($this->answers[$id]['origin'] ?? InterviewRepository::ORIGIN_TEXT),
            ];

            if (! $isCurrent) {
                $updated[] = mb_strtolower($this->questions[$id]['label']);
            }
        }

        $this->answers[$current]['reply'] = $updated === []
            ? __('Pronto! Atualizei essa regra e o assistente já segue a nova versão.')
            : __('Pronto! Atualizei essa regra e também ajustei: :rules.', ['rules' => implode(', ', $updated)]);

        unset($this->planned);
        $interviews->save($current, $this->answers);

        $this->finishEdit();
        $this->phase = 'answer';
    }

    /**
     * Pula a pergunta: a informação fica pendente.
     */
    public function skip(InterviewScript $script, InterviewRepository $interviews): void
    {
        $this->registerAnswer($script->skipped(), '', InterviewRepository::ORIGIN_SKIPPED, $interviews);
    }

    /**
     * "Isso mesmo": confirma o que foi entendido e segue.
     */
    public function confirmUnderstanding(): void
    {
        $this->goToNextQuestion();
    }

    /**
     * "Corrigir": abre o que foi ensinado, já preenchido, para ajustar.
     */
    public function correct(): void
    {
        if (($this->answers[$this->questionId]['answer'] ?? '') === '') {
            $this->answerAgain();

            return;
        }

        $this->startEdit(InterviewAssistant::MODE_CORRECT);
    }

    /**
     * Responde novamente a pergunta atual (por exemplo, uma que foi pulada).
     */
    public function answerAgain(): void
    {
        $this->transcript = '';
        $this->typedAnswer = '';
        $this->micState = 'idle';
        $this->micError = null;
        $this->phase = 'question';
    }

    /**
     * A partir do resumo, responde ou corrige uma informação e volta ao resumo.
     */
    public function answerNow(string $questionId): void
    {
        if (! array_key_exists($questionId, $this->questions)) {
            return;
        }

        $this->questionId = $questionId;
        $this->returnToSummary = true;

        if (($this->answers[$questionId]['status'] ?? null) === InterviewScript::STATUS_CONFIRMED) {
            $this->startEdit(InterviewAssistant::MODE_CORRECT);

            return;
        }

        $this->editMode = null;
        $this->inputMode = 'voice';
        $this->answerAgain();
    }

    public function pause(InterviewRepository $interviews): void
    {
        $this->micState = 'idle';
        $this->micError = null;
        $interviews->save($this->questionId, $this->answers);
        $this->phase = 'paused';
    }

    public function resume(): void
    {
        $this->returnToSummary = false;
        $this->goToNextQuestion();
    }

    /**
     * Apaga as respostas e volta para a introdução. Bloqueado depois de concluída: o perfil já orienta o atendimento.
     */
    public function restart(InterviewRepository $interviews): void
    {
        if (! $interviews->canRestart()) {
            return;
        }

        $interviews->reset();
        $this->reset('questionId', 'micState', 'inputMode', 'micError', 'transcript', 'typedAnswer', 'answers', 'returnToSummary', 'guide', 'editMode', 'editText', 'conflict');
        $this->phase = 'intro';
    }

    public function reviewAnswers(): void
    {
        $this->phase = 'summary';
    }

    /**
     * Confirma o resumo, monta o guia de atendimento e grava o perfil do negócio.
     */
    public function confirmProfile(InterviewAssistant $assistant, InterviewRepository $interviews): void
    {
        $this->guide = $assistant->serviceGuide($this->answers, $interviews->extras());
        $interviews->complete($this->answers, $this->guide);
        $this->phase = 'done';
    }

    /**
     * Abre a tela de edição do item atual: na correção, com o texto já ensinado; no complemento, em branco.
     */
    private function startEdit(string $mode): void
    {
        $this->editMode = $mode;
        $this->editText = $mode === InterviewAssistant::MODE_CORRECT ? ($this->answers[$this->questionId]['answer'] ?? '') : '';
        $this->conflict = null;
        $this->transcript = '';
        $this->typedAnswer = '';
        $this->micState = 'idle';
        $this->micError = null;
        $this->resetValidation();
        $this->phase = 'edit';
    }

    /**
     * Entende a resposta. Ao alterar algo já ensinado, antes confere se contradiz uma regra confirmada.
     */
    private function processAnswer(string $text, string $origin, InterviewAssistant $assistant, InterviewRepository $interviews): void
    {
        $mode = $this->editMode;

        if ($mode === InterviewAssistant::MODE_COMPLEMENT && ($this->answers[$this->questionId]['status'] ?? null) !== InterviewScript::STATUS_CONFIRMED) {
            $mode = null;
        }

        // O complemento final (regras de como o assistente trabalha) é conferido contra o que já foi ensinado já na primeira resposta.
        $isNewOnboarding = $mode === null && $this->questionId === InterviewScript::ONBOARDING;

        if ($mode !== null || $isNewOnboarding) {
            $conflictMode = $mode ?? InterviewAssistant::MODE_CORRECT;
            $found = $assistant->findConflict($this->questionId, $conflictMode, $text, $this->answers);

            if ($found !== null) {
                $this->conflict = [
                    'question_id' => $this->questionId,
                    'mode' => $conflictMode,
                    'new' => $isNewOnboarding,
                    'text' => trim($text),
                    'origin' => $origin,
                    'message' => $found['message'],
                    'rules' => array_map(fn (string $id): array => [
                        'id' => $id,
                        'label' => $this->questions[$id]['label'],
                        'summary' => $this->answers[$id]['summary'],
                    ], $found['rules']),
                    'prevail' => $found['prevail'],
                    'exception' => $found['exception'],
                ];
                $this->micState = 'idle';
                $this->phase = 'conflict';

                return;
            }
        }

        $answer = $this->composeAnswer($mode, $text);

        $this->registerAnswer($assistant->interpret($this->questionId, $answer, $this->answers, $this->question['question'] ?? null), $answer, $origin, $interviews);
    }

    /**
     * No complemento, junta o que já foi ensinado com o que foi acrescentado.
     */
    private function composeAnswer(?string $mode, string $text): string
    {
        $text = trim($text);

        if ($mode !== InterviewAssistant::MODE_COMPLEMENT) {
            return $text;
        }

        $previous = rtrim($this->answers[$this->questionId]['answer'] ?? '');

        if ($previous === '') {
            return $text;
        }

        return (preg_match('/[.!?]$/u', $previous) ? $previous : $previous.'.').' '.$text;
    }

    private function finishEdit(): void
    {
        $this->editMode = null;
        $this->editText = '';
        $this->conflict = null;
        $this->transcript = '';
        $this->typedAnswer = '';
        $this->micState = 'idle';
    }

    /**
     * @param  array{summary: string, status: string, reply: string}  $interpretation
     */
    private function registerAnswer(array $interpretation, string $answer, string $origin, InterviewRepository $interviews): void
    {
        $this->answers[$this->questionId] = [
            'answer' => trim($answer),
            'summary' => $interpretation['summary'],
            'status' => $interpretation['status'],
            'reply' => $interpretation['reply'],
            'origin' => $origin,
        ];

        unset($this->planned);
        $interviews->save($this->questionId, $this->answers);

        $this->finishEdit();
        $this->phase = 'answer';
    }

    /**
     * Vai para a próxima pergunta sem resposta; sem nenhuma (ou vindo do resumo), mostra o resumo.
     */
    private function goToNextQuestion(): void
    {
        $this->editMode = null;
        $this->editText = '';
        $this->conflict = null;
        $this->micState = 'idle';
        $this->micError = null;
        $this->transcript = '';
        $this->typedAnswer = '';
        $this->resetValidation();

        $next = collect($this->planned)->first(fn (string $id): bool => ! array_key_exists($id, $this->answers));

        if ($this->returnToSummary || $next === null) {
            $this->returnToSummary = false;
            $this->phase = 'summary';

            return;
        }

        $this->adaptQuestionsToBusiness();
        $this->questionId = $next;
        $this->phase = 'question';
    }

    /**
     * Com IA, reescreve as perguntas para o ramo do negócio (fora das simulações de demonstração).
     */
    private function adaptQuestionsToBusiness(): void
    {
        if ($this->simulate !== null) {
            return;
        }

        app(InterviewAssistant::class)->prepareQuestions($this->answers);
        unset($this->questions, $this->question);
    }
};
?>

<div class="flex flex-1 flex-col">
    {{-- Cabeçalho: progresso e pausa --}}
    @if (in_array($phase, ['intro', 'question', 'review', 'answer'], true))
        <div class="mb-6 flex items-center gap-3">
            <div
                class="flex flex-1 gap-1.5"
                role="progressbar"
                aria-label="{{ __('Progresso da entrevista') }}"
                aria-valuemin="0"
                aria-valuemax="{{ count($this->planned) }}"
                aria-valuenow="{{ $this->answeredCount }}"
                aria-valuetext="{{ __(':answered de :total perguntas respondidas', ['answered' => $this->answeredCount, 'total' => count($this->planned)]) }}"
            >
                @foreach ($this->planned as $plannedId)
                    <span @class([
                        'h-1.5 flex-1 rounded-full transition-colors',
                        'bg-success' => array_key_exists($plannedId, $answers),
                        'bg-brand' => ! array_key_exists($plannedId, $answers) && $plannedId === $questionId,
                        'bg-line' => ! array_key_exists($plannedId, $answers) && $plannedId !== $questionId,
                    ])></span>
                @endforeach
            </div>

            @if ($phase === 'intro')
                <a href="{{ route('inicio') }}" class="-mr-2 grid size-11 shrink-0 place-items-center rounded-full text-brand hover:bg-brand-soft" aria-label="{{ __('Fazer a entrevista depois') }}">
                    <x-icon name="x" />
                </a>
            @else
                <button type="button" wire:click="pause" class="-mr-2 grid size-11 shrink-0 place-items-center rounded-full text-brand hover:bg-brand-soft" aria-label="{{ __('Pausar a entrevista') }}">
                    <x-icon name="pause" />
                </button>
            @endif
        </div>
    @endif

    @switch($phase)
        {{-- Introdução --}}
        @case('intro')
            <div class="flex flex-1 flex-col lg:flex-none">
                <h1 class="text-2xl font-bold text-ink lg:text-3xl">{{ __('Vamos conhecer seu negócio?') }}</h1>
                <p class="mt-2 text-muted">{{ $this->opening }}</p>
                <p class="mt-2 text-muted">{{ __('São perguntas simples, uma de cada vez. Responda por áudio, do seu jeito, ou digite se preferir.') }}</p>
                <p class="mt-2 text-muted">{{ __('No final, você vê como o assistente vai atender os seus clientes, com base no que você ensinou.') }}</p>

                @if ($this->aiName)
                    <p class="mt-4 inline-flex items-center gap-2 self-start rounded-full bg-brand-soft px-3 py-1 text-xs font-semibold text-brand">
                        <x-icon name="sparkles" class="size-4" />
                        {{ __('Respostas entendidas por IA (:name)', ['name' => $this->aiName]) }}
                    </p>
                @endif

                <div class="my-10 flex flex-1 items-center justify-center lg:flex-none">
                    <x-mic-button state="idle" :label="__('Toque para começar')" wire:click="start" />
                </div>

                <div class="flex flex-col gap-3">
                    <x-button variant="secondary" icon="pencil" wire:click="start('text')" block>{{ __('Prefiro digitar') }}</x-button>

                    <div class="flex items-start gap-3 rounded-card bg-brand-soft p-4 text-sm text-ink">
                        <x-icon name="info" class="size-5 shrink-0 text-muted" />
                        <p>{{ __('Você pode pausar e continuar depois, se precisar. São :count perguntas, cerca de 5 minutos.', ['count' => count($this->planned)]) }}</p>
                    </div>
                </div>
            </div>
            @break

        {{-- Pergunta atual --}}
        @case('question')
            <div class="flex flex-1 flex-col lg:flex-none" wire:key="pergunta-{{ $questionId }}">
                <p class="text-sm font-semibold text-muted">{{ __('Pergunta :position de :total', ['position' => $this->position, 'total' => count($this->planned)]) }} · {{ $this->question['topic'] }}</p>

                <div class="mt-3 flex items-center gap-2 text-sm font-semibold text-ink">
                    <span class="grid size-8 place-items-center rounded-full bg-brand text-white"><x-icon name="sparkles" class="size-4" /></span>
                    {{ __('Assistente') }}
                </div>
                @if ($editMode === \App\Support\Ai\InterviewAssistant::MODE_COMPLEMENT)
                    <h1 class="mt-3 text-2xl font-bold text-ink">{{ __('O que você quer acrescentar?') }}</h1>
                    <p class="mt-1 text-muted">{{ __('Hoje eu sei:') }} {{ $answers[$questionId]['summary'] ?? '' }}</p>
                @else
                    <h1 class="mt-3 text-2xl font-bold text-ink">{{ $this->question['question'] }}</h1>
                    <p class="mt-1 text-muted">{{ $this->question['hint'] }}</p>
                @endif

                @if ($micError)
                    <div class="mt-6 rounded-card border border-danger/30 bg-danger-soft p-4" role="alert">
                        <div class="flex items-start gap-3">
                            <x-icon name="alert" class="size-5 shrink-0 text-danger" />
                            <div class="text-sm">
                                @if ($micError === 'denied')
                                    <p class="font-semibold text-ink">{{ __('O microfone está bloqueado') }}</p>
                                    <p class="mt-1 text-ink/80">{{ __('Para liberar, toque no cadeado ao lado do endereço do site, permita o microfone e tente de novo. Enquanto isso, você pode digitar a resposta.') }}</p>
                                @else
                                    <p class="font-semibold text-ink">{{ __('Não consegui ouvir sua resposta') }}</p>
                                    <p class="mt-1 text-ink/80">{{ __('Confira se o microfone não está sendo usado por outro app e fale um pouco mais perto do celular. Se continuar, digite a resposta.') }}</p>
                                @endif
                            </div>
                        </div>
                        <div class="mt-4 flex flex-col gap-2 sm:flex-row">
                            <x-button variant="secondary" size="sm" icon="arrow-path" wire:click="dismissError">{{ __('Tentar de novo') }}</x-button>
                            <x-button variant="secondary" size="sm" icon="pencil" wire:click="useTyping">{{ __('Digitar resposta') }}</x-button>
                        </div>
                    </div>
                @endif

                @if ($inputMode === 'text')
                    <form wire:submit="submitTyped" class="mt-6 flex flex-1 flex-col lg:flex-none" novalidate>
                        <x-textarea :label="__('Sua resposta')" wire:model="typedAnswer" rows="4" :placeholder="__('Escreva aqui do seu jeito')" autofocus />

                        <div class="mt-auto flex flex-col gap-3 pt-8 lg:mt-0">
                            <x-button type="submit" size="lg" icon-right="arrow-right" block wire:loading.attr="disabled" wire:target="submitTyped">
                                <span wire:loading.remove wire:target="submitTyped">{{ __('Enviar resposta') }}</span>
                                <span wire:loading wire:target="submitTyped">{{ __('Entendendo...') }}</span>
                            </x-button>
                            <div class="flex gap-3">
                                <x-button variant="ghost" icon="microphone" wire:click="useVoice" class="flex-1">{{ __('Usar a voz') }}</x-button>
                                @if ($editMode !== null)
                                    <x-button variant="ghost" wire:click="cancelEdit" class="flex-1">{{ __('Cancelar') }}</x-button>
                                @else
                                    <x-button variant="ghost" wire:click="skip" class="flex-1">{{ __('Pular pergunta') }}</x-button>
                                @endif
                            </div>
                        </div>
                    </form>
                @else
                    <div class="flex flex-1 flex-col lg:flex-none">
                        <div class="my-10 flex flex-1 flex-col items-center justify-center lg:flex-none">
                            <x-voice-recorder :state="$micState" :real-voice="$this->usesRealVoice" :simulate="$simulate" />

                            @if ($micState === 'processing' && ! $this->usesRealVoice)
                                <div wire:key="processando-{{ $questionId }}" x-init="setTimeout(() => $wire.transcribe(), 1500)"></div>
                            @endif
                        </div>

                        <div class="flex gap-3">
                            <x-button variant="ghost" icon="pencil" wire:click="useTyping" class="flex-1" :disabled="$micState !== 'idle'">{{ __('Prefiro digitar') }}</x-button>
                            @if ($editMode !== null)
                                <x-button variant="ghost" wire:click="cancelEdit" class="flex-1" :disabled="$micState !== 'idle'">{{ __('Cancelar') }}</x-button>
                            @else
                                <x-button variant="ghost" wire:click="skip" class="flex-1" :disabled="$micState !== 'idle'">{{ __('Pular pergunta') }}</x-button>
                            @endif
                        </div>
                    </div>
                @endif
            </div>
            @break

        {{-- Revisão da transcrição --}}
        @case('review')
            <form wire:submit="submitTranscript" class="flex flex-1 flex-col lg:flex-none" novalidate>
                <p class="text-sm font-semibold text-muted">{{ __('Pergunta :position de :total', ['position' => $this->position, 'total' => count($this->planned)]) }} · {{ $this->question['topic'] }}</p>
                <p class="mt-3 text-sm text-muted">{{ $this->question['question'] }}</p>
                <h1 class="mt-1 text-2xl font-bold text-ink">{{ __('Confira o que eu entendi') }}</h1>
                <p class="mt-1 text-muted">{{ __('Se alguma palavra saiu errada, é só corrigir o texto.') }}</p>

                <div class="mt-6">
                    <x-textarea :label="__('Sua resposta')" wire:model="transcript" rows="5" />
                </div>

                <div class="mt-auto flex flex-col gap-3 pt-8 lg:mt-0">
                    <x-button type="submit" size="lg" icon="check" block wire:loading.attr="disabled" wire:target="submitTranscript">
                        <span wire:loading.remove wire:target="submitTranscript">{{ __('Está certo, enviar') }}</span>
                        <span wire:loading wire:target="submitTranscript">{{ __('Entendendo...') }}</span>
                    </x-button>
                    <x-button variant="secondary" icon="microphone" wire:click="recordAgain" block>{{ __('Gravar de novo') }}</x-button>
                </div>
            </form>
            @break

        {{-- Resposta do assistente e confirmação do entendido --}}
        @case('answer')
            @php($current = $answers[$questionId])
            <div class="flex flex-1 flex-col lg:flex-none">
                <p class="text-sm font-semibold text-muted">{{ __('Pergunta :position de :total', ['position' => $this->position, 'total' => count($this->planned)]) }} · {{ $this->question['topic'] }}</p>

                <div class="mt-4 flex flex-col gap-3" aria-live="polite">
                    <div class="max-w-[85%] self-start rounded-card rounded-tl-sm bg-surface px-4 py-3 text-sm text-ink shadow-card">
                        {{ $this->question['question'] }}
                    </div>

                    <div class="max-w-[85%] self-end rounded-card rounded-tr-sm bg-brand px-4 py-3 text-sm text-white">
                        @if ($current['answer'] !== '')
                            {{ $current['answer'] }}
                        @else
                            <span class="italic text-white/80">{{ __('Pulei esta pergunta') }}</span>
                        @endif
                        <span class="mt-1 flex items-center justify-end gap-1 text-xs text-white/70">
                            <x-icon :name="$current['origin'] === 'voice' ? 'microphone' : ($current['origin'] === 'text' ? 'pencil' : 'arrow-right')" class="size-3" />
                            {{ __(\App\Support\Demo\InterviewRepository::ORIGINS[$current['origin']]) }}
                        </span>
                    </div>

                    <div class="flex max-w-[85%] items-start gap-2 self-start">
                        <span class="grid size-8 shrink-0 place-items-center rounded-full bg-brand text-white"><x-icon name="sparkles" class="size-4" /></span>
                        <div class="rounded-card rounded-tl-sm bg-surface px-4 py-3 text-sm text-ink shadow-card">{{ $current['reply'] }}</div>
                    </div>
                </div>

                @if ($current['status'] === \App\Support\Demo\InterviewScript::STATUS_CONFIRMED)
                    <x-card class="mt-6 border-l-4 border-success">
                        <p class="text-xs font-semibold tracking-wide text-muted uppercase">{{ __('O que eu entendi') }}</p>
                        <p class="mt-1 font-semibold text-ink">{{ $current['summary'] }}</p>
                        <p class="mt-2 text-sm text-muted">{{ __('Está certo?') }}</p>
                    </x-card>

                    <div class="mt-auto flex flex-col gap-3 pt-8 lg:mt-0">
                        <x-button size="lg" icon="check" wire:click="confirmUnderstanding" block>{{ __('Isso mesmo') }}</x-button>
                        <x-button variant="secondary" icon="pencil" wire:click="correct" block>{{ __('Corrigir') }}</x-button>
                    </div>
                @else
                    <x-card class="mt-6 border-l-4 border-warning">
                        <div class="flex items-center gap-2">
                            <x-badge>{{ __('Pendente') }}</x-badge>
                            <p class="text-sm font-semibold text-ink">{{ $this->question['label'] }}</p>
                        </div>
                        <p class="mt-2 text-sm text-muted">{{ __('Fica marcado para completar depois. Até lá, o assistente avisa o cliente que vai confirmar com você.') }}</p>
                    </x-card>

                    <div class="mt-auto flex flex-col gap-3 pt-8 lg:mt-0">
                        <x-button size="lg" icon-right="arrow-right" wire:click="confirmUnderstanding" block>{{ __('Continuar') }}</x-button>
                        <x-button variant="secondary" icon="microphone" wire:click="answerAgain" block>{{ __('Responder agora') }}</x-button>
                    </div>
                @endif
            </div>
            @break

        {{-- Corrigir ou complementar algo já ensinado --}}
        @case('edit')
            @php($isComplement = $editMode === \App\Support\Ai\InterviewAssistant::MODE_COMPLEMENT)
            <form wire:submit="submitEdit" class="flex flex-1 flex-col lg:flex-none" novalidate>
                <p class="text-sm font-semibold text-muted">{{ $this->question['label'] }}</p>
                <h1 class="mt-1 text-2xl font-bold text-ink">{{ $isComplement ? __('Complementar o que ensinei') : __('Corrigir o que ensinei') }}</h1>
                <p class="mt-1 text-muted">
                    {{ $isComplement ? __('Escreva só o que falta. Eu junto com o que já sei.') : __('Seu texto já está aqui. Ajuste do jeito que quiser.') }}
                    {{ __('Se for contra uma regra que você já ensinou, eu aviso antes de salvar.') }}
                </p>

                @if (($answers[$questionId]['summary'] ?? '') !== '')
                    <x-card class="mt-6 border-l-4 border-success">
                        <p class="text-xs font-semibold tracking-wide text-muted uppercase">{{ __('O que eu sei hoje') }}</p>
                        <p class="mt-1 text-sm text-ink">{{ $answers[$questionId]['summary'] }}</p>
                    </x-card>
                @endif

                <div class="mt-6">
                    <x-textarea
                        :label="$isComplement ? __('O que você quer acrescentar?') : __('Como deve ficar')"
                        wire:model="editText"
                        rows="5"
                        :placeholder="$isComplement ? __('Ex.: Também faço limpeza de janela, mas só no térreo.') : ''"
                        autofocus
                    />
                </div>

                <div class="mt-auto flex flex-col gap-3 pt-8 lg:mt-0">
                    <x-button type="submit" size="lg" icon="check" block wire:loading.attr="disabled" wire:target="submitEdit">
                        <span wire:loading.remove wire:target="submitEdit">{{ $isComplement ? __('Acrescentar') : __('Salvar correção') }}</span>
                        <span wire:loading wire:target="submitEdit">{{ __('Conferindo com suas regras...') }}</span>
                    </x-button>
                    <div class="flex gap-3">
                        <x-button variant="ghost" icon="microphone" wire:click="speakEdit" class="flex-1">{{ __('Falar') }}</x-button>
                        <x-button variant="ghost" wire:click="cancelEdit" class="flex-1">{{ __('Cancelar') }}</x-button>
                    </div>
                </div>
            </form>
            @break

        {{-- O que foi ensinado contradiz uma regra já confirmada --}}
        @case('conflict')
            <div class="flex flex-1 flex-col lg:flex-none">
                <p class="text-sm font-semibold text-muted">{{ $this->question['label'] }}</p>
                <h1 class="mt-1 text-2xl font-bold text-ink">{{ __('Isso vai contra uma regra sua') }}</h1>

                <div class="mt-4 flex items-start gap-3 rounded-card bg-warning-soft p-4 text-sm text-ink" role="alert">
                    <x-icon name="alert" class="size-5 shrink-0 text-warning-strong" />
                    <p>{{ $conflict['message'] }}</p>
                </div>

                <div class="mt-6 flex flex-col gap-3">
                    <x-card>
                        <p class="text-xs font-semibold tracking-wide text-muted uppercase">{{ __('O que você escreveu agora') }}</p>
                        <p class="mt-1 text-sm text-ink">{{ $conflict['text'] }}</p>
                    </x-card>
                    <x-card>
                        <p class="text-xs font-semibold tracking-wide text-muted uppercase">{{ trans_choice('Regra que já existe|Regras que já existem', count($conflict['rules'])) }}</p>
                        <ul class="mt-1 space-y-2">
                            @foreach ($conflict['rules'] as $rule)
                                <li class="text-sm text-ink" wire:key="regra-{{ $rule['id'] }}">
                                    <span class="font-semibold">{{ $rule['label'] }}:</span> {{ $rule['summary'] }}
                                </li>
                            @endforeach
                        </ul>
                    </x-card>
                </div>

                <h2 class="mt-6 text-sm font-semibold text-muted">{{ __('O que você prefere?') }}</h2>
                <div class="mt-2 flex flex-col gap-3">
                    @foreach (['prevail' => __('Vale o novo'), 'exception' => __('Abrir uma exceção')] as $choice => $title)
                        @if ($conflict[$choice] !== [])
                            <button
                                type="button"
                                wire:click="resolveConflict('{{ $choice }}')"
                                wire:loading.attr="disabled"
                                class="rounded-card border border-line bg-surface p-4 text-left shadow-card transition-colors hover:border-brand hover:bg-brand-soft"
                            >
                                <span class="flex items-center gap-2 font-semibold text-ink">
                                    <x-icon :name="$choice === 'prevail' ? 'arrow-path' : 'plus'" class="size-5 text-brand" />
                                    {{ $title }}
                                </span>
                                <span class="mt-1 block text-xs text-muted">{{ $choice === 'prevail' ? __('A regra antiga é trocada pelo que você escreveu. Fica assim:') : __('A regra antiga continua valendo, com essa exceção. Fica assim:') }}</span>
                                <span class="mt-2 block space-y-1">
                                    @foreach ($conflict[$choice] as $id => $summary)
                                        <span class="block text-sm text-ink"><span class="font-semibold">{{ $this->questions[$id]['label'] }}:</span> {{ $summary }}</span>
                                    @endforeach
                                </span>
                            </button>
                        @endif
                    @endforeach
                </div>

                <div class="mt-6 flex flex-col gap-3">
                    <x-button variant="secondary" icon="pencil" wire:click="resolveConflict('rewrite')" block>{{ __('Reescrever o que escrevi') }}</x-button>
                    @unless ($conflict['new'] ?? false)
                        <x-button variant="ghost" wire:click="resolveConflict('keep')" block>{{ __('Manter como estava') }}</x-button>
                    @endunless
                </div>
            </div>
            @break

        {{-- Pausada (também ao voltar com respostas guardadas) --}}
        @case('paused')
            <div class="flex flex-1 flex-col items-center justify-center text-center lg:flex-none">
                <span class="grid size-16 place-items-center rounded-full bg-brand-soft text-brand">
                    <x-icon name="pause" class="size-8" />
                </span>
                <h1 class="mt-4 text-2xl font-bold text-ink">{{ __('Entrevista pausada') }}</h1>
                <p class="mt-2 max-w-sm text-muted">{{ __('Suas respostas ficam guardadas. Quando quiser, você continua de onde parou.') }}</p>

                <x-card class="mt-6 w-full text-left">
                    <div class="flex items-center justify-between text-sm">
                        <span class="font-semibold text-ink">{{ __('Respondidas') }}</span>
                        <span class="text-muted">{{ __(':answered de :total', ['answered' => $this->answeredCount, 'total' => count($this->planned)]) }}</span>
                    </div>
                    <div class="mt-2 h-2 overflow-hidden rounded-full bg-line">
                        <div class="h-full rounded-full bg-success" style="width: {{ count($this->planned) > 0 ? round($this->answeredCount / count($this->planned) * 100) : 0 }}%"></div>
                    </div>
                </x-card>
            </div>

            <div class="mt-8 flex flex-col gap-3">
                @if ($this->answeredCount >= count($this->planned))
                    <x-button size="lg" icon="check-circle" wire:click="resume" block>{{ __('Ver resumo') }}</x-button>
                @else
                    <x-button size="lg" icon="microphone" wire:click="resume" block>{{ __('Continuar agora') }}</x-button>
                @endif
                <x-button variant="secondary" :href="route('inicio')" block>{{ __('Sair e continuar depois') }}</x-button>
                <x-button variant="ghost" icon="arrow-path" x-on:click="$dispatch('open-modal', 'recomecar-entrevista')" block>{{ __('Recomeçar do zero') }}</x-button>
            </div>
            @break

        {{-- Resumo final do perfil --}}
        @case('summary')
            <div class="flex flex-1 flex-col lg:flex-none">
                <h1 class="text-2xl font-bold text-ink">{{ __('Confira o que aprendi') }}</h1>
                <p class="mt-1 text-muted">{{ __('Antes de salvar, veja se está tudo certo. Você pode corrigir qualquer item.') }}</p>

                <div class="mt-4 flex flex-wrap gap-2">
                    <x-badge tone="success" icon="check">{{ trans_choice(':count confirmada|:count confirmadas', $this->counts['confirmed']) }}</x-badge>
                    @if ($this->counts['pending'] > 0)
                        <x-badge tone="warning" icon="alert">{{ trans_choice(':count pendente|:count pendentes', $this->counts['pending']) }}</x-badge>
                    @endif
                </div>

                @if ($this->counts['pending'] > 0)
                    <div class="mt-4 flex items-start gap-3 rounded-card bg-warning-soft p-4 text-sm text-ink">
                        <x-icon name="info" class="size-5 shrink-0 text-warning-strong" />
                        <p>{{ __('O que ficou pendente não será inventado: o assistente avisa o cliente que vai confirmar com você.') }}</p>
                    </div>
                @endif

                <div class="mt-6 flex flex-col gap-4">
                    @foreach ($this->profileSections as $section)
                        <section aria-labelledby="secao-{{ $loop->index }}">
                            <h2 id="secao-{{ $loop->index }}" class="mb-2 text-sm font-semibold text-muted">{{ $section['title'] }}</h2>
                            <x-card :padding="false" class="divide-y divide-line">
                                @foreach ($section['items'] as $item)
                                    <div class="flex items-start gap-3 p-4" wire:key="item-{{ $item['id'] }}">
                                        @if ($item['status'] === \App\Support\Demo\InterviewScript::STATUS_CONFIRMED)
                                            <x-icon name="check-circle" class="mt-0.5 size-5 shrink-0 text-success" />
                                        @else
                                            <x-icon name="alert" class="mt-0.5 size-5 shrink-0 text-warning" />
                                        @endif

                                        <div class="min-w-0 flex-1">
                                            <p class="text-xs font-semibold text-muted">{{ $item['label'] }}</p>
                                            <p @class(['mt-0.5 text-sm', 'text-ink' => $item['status'] === 'confirmed', 'italic text-muted' => $item['status'] !== 'confirmed'])>{{ $item['value'] }}</p>
                                            <p class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-muted">
                                                <x-badge>{{ $item['status'] === \App\Support\Demo\InterviewScript::STATUS_CONFIRMED ? __('Confirmado') : __('Pendente') }}</x-badge>
                                                <span>{{ __('Origem:') }} {{ $item['origin'] }}</span>
                                            </p>
                                        </div>

                                        @if ($item['id'] !== 'identity')
                                            <div class="flex shrink-0 flex-col items-end gap-1">
                                                @if ($item['status'] === \App\Support\Demo\InterviewScript::STATUS_CONFIRMED)
                                                    <x-button variant="ghost" size="sm" icon="pencil" wire:click="answerNow('{{ $item['id'] }}')">{{ __('Corrigir') }}</x-button>
                                                    <x-button variant="ghost" size="sm" icon="plus" wire:click="complement('{{ $item['id'] }}')">{{ __('Complementar') }}</x-button>
                                                @else
                                                    <x-button variant="ghost" size="sm" wire:click="answerNow('{{ $item['id'] }}')">{{ __('Responder') }}</x-button>
                                                @endif
                                            </div>
                                        @endif
                                    </div>
                                @endforeach
                            </x-card>
                        </section>
                    @endforeach
                </div>

                <div class="mt-8 flex flex-col gap-3">
                    <x-button size="lg" icon="check" wire:click="confirmProfile" block wire:loading.attr="disabled" wire:target="confirmProfile">
                        <span wire:loading.remove wire:target="confirmProfile">{{ __('Confirmar e salvar perfil') }}</span>
                        <span wire:loading wire:target="confirmProfile">{{ __('Salvando...') }}</span>
                    </x-button>
                    <x-button variant="secondary" wire:click="pause" block>{{ __('Continuar depois') }}</x-button>
                </div>
            </div>
            @break

        {{-- Perfil salvo --}}
        @case('done')
            <div class="flex flex-1 flex-col items-center justify-center text-center lg:flex-none">
                <span class="grid size-16 place-items-center rounded-full bg-success-soft text-success">
                    <x-icon name="check-circle" class="size-9" />
                </span>
                <h1 class="mt-4 text-2xl font-bold text-ink">{{ __('Perfil salvo!') }}</h1>
                <p class="mt-2 max-w-sm text-muted">
                    {{ __('O assistente já sabe como você trabalha.') }}
                    @if ($this->counts['pending'] > 0)
                        {{ trans_choice('Ficou :count informação pendente: você completa quando quiser.|Ficaram :count informações pendentes: você completa quando quiser.', $this->counts['pending']) }}
                    @endif
                </p>

                <x-card class="mt-6 w-full text-left">
                    <div class="flex items-center justify-between text-sm">
                        <span class="font-semibold text-ink">{{ __('Conhecimento do seu negócio') }}</span>
                        <span class="font-semibold text-success">{{ $this->knowledgeProgress }}%</span>
                    </div>
                    <div class="mt-2 h-2 overflow-hidden rounded-full bg-line">
                        <div class="h-full rounded-full bg-success" style="width: {{ $this->knowledgeProgress }}%"></div>
                    </div>
                </x-card>
            </div>

            @if ($guide)
                <section class="mt-6" aria-labelledby="guia-atendimento">
                    <h2 id="guia-atendimento" class="text-lg font-bold text-ink">{{ __('Como vou atender seus clientes') }}</h2>
                    <p class="mt-1 text-sm text-muted">
                        {{ __('É isso que o assistente segue nas conversas.') }}
                        {{ $guide['source'] === \App\Support\Ai\InterviewAssistant::SOURCE_AI ? __('Montado pela IA a partir das suas respostas.') : __('Montado a partir das suas respostas.') }}
                        {{ __('Para mudar algo, revise as respostas.') }}
                    </p>

                    <x-card class="mt-3">
                        <ul class="space-y-3">
                            @foreach ($guide['instructions'] as $instruction)
                                <li class="flex items-start gap-3 text-sm text-ink" wire:key="instrucao-{{ $loop->index }}">
                                    <x-icon name="check-circle" class="mt-0.5 size-5 shrink-0 text-success" />
                                    <span>{{ $instruction }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </x-card>

                    @if ($guide['example'] !== '')
                        <p class="mt-4 text-xs font-semibold tracking-wide text-muted uppercase">{{ __('Exemplo de resposta a um cliente') }}</p>
                        <div class="mt-2 flex max-w-[90%] items-start gap-2">
                            <span class="grid size-8 shrink-0 place-items-center rounded-full bg-brand text-white"><x-icon name="sparkles" class="size-4" /></span>
                            <div class="rounded-card rounded-tl-sm bg-surface px-4 py-3 text-sm text-ink shadow-card">{{ $guide['example'] }}</div>
                        </div>
                    @endif
                </section>
            @endif

            <div class="mt-8 flex flex-col gap-3">
                <x-button size="lg" :href="route('inicio')" icon-right="arrow-right" block>{{ __('Ir para o início') }}</x-button>
                <x-button variant="secondary" icon="sparkles" :href="route('conhecimento')" block>{{ __('Ver o que ele sabe e ensinar mais') }}</x-button>
            </div>
            @break
    @endswitch

    <x-modal
        name="recomecar-entrevista"
        :title="__('Recomeçar a entrevista?')"
        :description="__('As respostas que você já deu serão apagadas e começamos da primeira pergunta.')"
        :confirm-label="__('Recomeçar')"
        confirm-action="restart"
        variant="danger"
        icon="arrow-path"
    />
</div>
