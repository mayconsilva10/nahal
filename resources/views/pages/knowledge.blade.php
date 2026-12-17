<?php

use App\Support\Ai\KnowledgeCoach;
use App\Support\Demo\InterviewRepository;
use App\Support\Demo\InterviewScript;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Ensine seu assistente (§8.6, §9.2): o que o assistente sabe, mostrado como exemplos de conversa
 * ("se um cliente perguntar..., eu respondo..."), o que falta ensinar, um botão único para ensinar qualquer coisa
 * falando do seu jeito e um teste em que o prestador finge ser cliente.
 *
 * Pensada para quem tem pouca familiaridade com tecnologia: uma ação por tela, voz em primeiro lugar,
 * sem termos técnicos, e tudo o que for aprendido é mostrado antes de ser guardado.
 *
 * Simulações: ?simular=voz (não pede o microfone) e ?simular=microfone-negado.
 */
new #[Title('Ensine seu assistente')] class extends Component
{
    public const SIMULATIONS = ['voz', 'microfone-negado'];

    /**
     * Formas de ensinar: free (qualquer coisa), answer (responder o que falta), change (mudar o que já sabe), fix (corrigir uma resposta do teste).
     */
    public const MODES = ['free', 'answer', 'change', 'fix'];

    private const MAX_AUDIO_LENGTH = 6_000_000;

    private const CHAT_LIMIT = 20;

    /**
     * Fase da tela: overview, teach, preview ou test.
     */
    public string $phase = 'overview';

    public string $mode = 'free';

    public ?string $topicId = null;

    /**
     * Forma de falar: voice ou text.
     */
    public string $inputMode = 'voice';

    /**
     * Estado do microfone: idle, recording, processing.
     */
    public string $micState = 'idle';

    /**
     * Erro do microfone: denied (permissão negada) ou failed (falha na gravação).
     */
    public ?string $micError = null;

    public string $text = '';

    /**
     * O texto veio da fala (a tela pede para conferir o que foi ouvido).
     */
    public bool $heard = false;

    public string $origin = InterviewRepository::ORIGIN_TEXT;

    /**
     * O que foi entendido, mostrado antes de guardar.
     *
     * @var array{understood: bool, topic: string, summary: string, client: string, reply: string, message: string}|null
     */
    public ?array $lesson = null;

    /**
     * Pergunta e resposta do teste que o prestador quer corrigir.
     *
     * @var array{client: string, reply: string}|null
     */
    public ?array $testContext = null;

    /**
     * Conversa de teste.
     *
     * @var list<array{from: string, text: string, action?: string, reason?: string}>
     */
    public array $chat = [];

    public string $testMessage = '';

    public ?string $notice = null;

    public ?string $extraToForget = null;

    /**
     * Os exemplos de conversa que faltavam já foram pedidos à IA.
     */
    public bool $examplesReady = false;

    public ?string $simulate = null;

    public function mount(): void
    {
        $simulate = request()->query('simular');
        $this->simulate = in_array($simulate, self::SIMULATIONS, true) ? $simulate : null;
    }

    /**
     * @return list<array{id: string, icon: string, title: string, question: string, hint: string, confirmed: bool, summary: string, client: ?string, reply: ?string}>
     */
    #[Computed]
    public function topics(): array
    {
        return app(KnowledgeCoach::class)->topics(withFallback: $this->examplesReady);
    }

    /**
     * @return list<array{id: string, text: string, origin: string}>
     */
    #[Computed]
    public function extras(): array
    {
        return app(InterviewRepository::class)->extras();
    }

    #[Computed]
    public function knownCount(): int
    {
        return count(array_filter($this->topics, fn (array $topic): bool => $topic['confirmed']));
    }

    #[Computed]
    public function hasStarted(): bool
    {
        $state = app(InterviewRepository::class)->state();

        return $state['completed'] || $state['answers'] !== [];
    }

    #[Computed]
    public function usesRealVoice(): bool
    {
        return app(KnowledgeCoach::class)->isEnabled();
    }

    /**
     * Assunto escolhido para ensinar (nulo no "ensinar algo novo").
     *
     * @return array{id: string, icon: string, title: string, question: string, hint: string, confirmed: bool, summary: string, client: ?string, reply: ?string}|null
     */
    #[Computed]
    public function topic(): ?array
    {
        return collect($this->topics)->firstWhere('id', $this->topicId);
    }

    /**
     * Assunto do que foi entendido, para mostrar ícone e nome na conferência.
     *
     * @return array{icon: string, title: string}
     */
    #[Computed]
    public function lessonTopic(): array
    {
        $topic = collect($this->topics)->firstWhere('id', $this->lesson['topic'] ?? null);

        return $topic !== null
            ? ['icon' => $topic['icon'], 'title' => $topic['title']]
            : ['icon' => 'sparkles', 'title' => __('Regra nova')];
    }

    /**
     * Perguntas prontas para começar o teste.
     *
     * @return list<string>
     */
    #[Computed]
    public function suggestions(): array
    {
        $presentation = app(InterviewScript::class)->presentation();

        return collect(['pricing', 'hours', 'payment', 'region', InterviewScript::ONBOARDING])
            ->filter(fn (string $id): bool => ($presentation[$id]['client_question'] ?? '') !== '')
            ->map(fn (string $id): string => $presentation[$id]['client_question'])
            ->values()
            ->all();
    }

    /**
     * Pede à IA os exemplos de conversa que ainda não existem (chamado depois que a tela aparece).
     */
    public function loadExamples(KnowledgeCoach $coach): void
    {
        $coach->prepareExamples();
        $this->examplesReady = true;
        unset($this->topics);
    }

    /**
     * "Ensinar algo novo": o prestador fala qualquer coisa e o assistente descobre onde guardar.
     */
    public function teach(): void
    {
        $this->startTeaching('free');
    }

    /**
     * Responde algo que o assistente ainda não sabe.
     */
    public function answer(string $topicId): void
    {
        $this->startTeaching('answer', $topicId);
    }

    /**
     * Muda o que o assistente já sabe sobre um assunto.
     */
    public function change(string $topicId): void
    {
        $this->startTeaching('change', $topicId);
    }

    /**
     * No teste, "Não é assim": explica como o assistente devia ter respondido.
     */
    public function fix(int $index): void
    {
        $reply = $this->chat[$index] ?? null;
        $question = collect(array_slice($this->chat, 0, $index))->last(fn (array $message): bool => $message['from'] === 'client');

        if ($reply === null || $reply['from'] !== 'assistant' || $question === null) {
            return;
        }

        $this->startTeaching('fix');
        $this->testContext = ['client' => $question['text'], 'reply' => $reply['text']];
    }

    public function startRecording(): void
    {
        $this->micError = null;
        $this->micState = 'recording';
    }

    public function stopRecording(): void
    {
        if ($this->micState === 'recording') {
            $this->micState = 'processing';
        }
    }

    /**
     * Sem IA, a fala é simulada com um exemplo.
     */
    public function simulateTranscription(KnowledgeCoach $coach): void
    {
        if ($this->micState !== 'processing') {
            return;
        }

        $this->heard($coach->sampleSpeech($this->topicId));
    }

    /**
     * Recebe a fala gravada (base64) e transcreve com a IA.
     */
    public function receiveAudio(string $audio, string $mimeType, KnowledgeCoach $coach): void
    {
        $content = strlen($audio) <= self::MAX_AUDIO_LENGTH ? base64_decode($audio, true) : false;
        $text = $content !== false && $content !== '' ? $coach->transcribe($content, $mimeType) : null;

        if ($text === null) {
            $this->recordingFailed();

            return;
        }

        $this->heard($text);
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

    public function useTyping(): void
    {
        $this->micState = 'idle';
        $this->micError = null;
        $this->inputMode = 'text';
    }

    public function useVoice(): void
    {
        $this->resetValidation();
        $this->text = '';
        $this->heard = false;
        $this->origin = InterviewRepository::ORIGIN_TEXT;
        $this->micState = 'idle';
        $this->micError = null;
        $this->inputMode = 'voice';
    }

    /**
     * Entende o que foi falado ou escrito e mostra como vai ficar, antes de guardar.
     */
    public function learn(KnowledgeCoach $coach): void
    {
        $this->validate(
            ['text' => ['required', 'string', 'min:2', 'max:500']],
            ['text.required' => __('Fale ou escreva o que você quer me ensinar.')],
            ['text' => __('texto')],
        );

        $this->lesson = $coach->learn($this->text, $this->mode === 'fix' ? null : $this->topicId, $this->testContext);
        $this->phase = 'preview';
    }

    /**
     * "Isso mesmo": guarda o que foi aprendido e volta (para o teste, se a correção veio de lá).
     */
    public function save(KnowledgeCoach $coach): void
    {
        if ($this->lesson === null || ! $this->lesson['understood']) {
            return;
        }

        $coach->save($this->lesson, $this->text, $this->origin);
        $title = $this->lessonTopic['title'];
        $returnToTest = $this->mode === 'fix';

        $this->resetTeaching();
        unset($this->topics, $this->extras, $this->knownCount, $this->hasStarted);

        if ($returnToTest) {
            $this->phase = 'test';
            $this->notice = __('Pronto, aprendi! Pergunte de novo para ver a resposta nova.');

            return;
        }

        $this->phase = 'overview';
        $this->notice = __('Pronto, aprendi! Guardei em “:title”.', ['title' => $title]);
    }

    /**
     * "Não foi isso": volta para falar de novo.
     */
    public function tryAgain(): void
    {
        $this->lesson = null;
        $this->useVoice();
        $this->phase = 'teach';
    }

    /**
     * Desiste de ensinar e volta para onde estava.
     */
    public function cancel(): void
    {
        $returnToTest = $this->mode === 'fix';
        $this->resetTeaching();
        $this->phase = $returnToTest ? 'test' : 'overview';
    }

    public function openTest(): void
    {
        $this->notice = null;
        $this->phase = 'test';
    }

    public function closeTest(): void
    {
        $this->notice = null;
        $this->phase = 'overview';
    }

    /**
     * Envia a mensagem do "cliente" no teste e mostra a resposta do assistente.
     */
    public function sendTest(KnowledgeCoach $coach): void
    {
        $this->validate(
            ['testMessage' => ['required', 'string', 'max:300']],
            ['testMessage.required' => __('Escreva o que um cliente perguntaria.')],
            ['testMessage' => __('mensagem')],
        );

        $this->ask(trim($this->testMessage), $coach);
        $this->testMessage = '';
    }

    /**
     * Usa uma das perguntas prontas no teste.
     */
    public function askSuggestion(int $index, KnowledgeCoach $coach): void
    {
        $question = $this->suggestions[$index] ?? null;

        if ($question !== null) {
            $this->ask($question, $coach);
        }
    }

    public function clearTest(): void
    {
        $this->chat = [];
        $this->notice = null;
        $this->resetValidation();
    }

    /**
     * Pergunta antes de apagar uma regra extra.
     */
    public function confirmForget(string $id): void
    {
        $this->extraToForget = $id;
        $this->dispatch('open-modal', name: 'esquecer-regra');
    }

    public function forget(KnowledgeCoach $coach): void
    {
        if ($this->extraToForget === null) {
            return;
        }

        $coach->forgetExtra($this->extraToForget);
        $this->extraToForget = null;
        unset($this->extras);
        $this->dispatch('close-modal', name: 'esquecer-regra');
        $this->notice = __('Pronto, esqueci essa regra.');
    }

    private function ask(string $question, KnowledgeCoach $coach): void
    {
        $this->notice = null;
        $this->chat[] = ['from' => 'client', 'text' => $question];

        $answer = $coach->answerAsClient(array_map(
            fn (array $message): array => ['from' => $message['from'], 'text' => $message['text']],
            array_slice($this->chat, -self::CHAT_LIMIT),
        ));

        $this->chat[] = ['from' => 'assistant', 'text' => $answer['reply'], 'action' => $answer['action'], 'reason' => $answer['reason']];
        $this->chat = array_slice($this->chat, -self::CHAT_LIMIT);
    }

    private function startTeaching(string $mode, ?string $topicId = null): void
    {
        if ($topicId !== null && collect($this->topics)->firstWhere('id', $topicId) === null) {
            return;
        }

        $this->resetTeaching();
        $this->mode = $mode;
        $this->topicId = $topicId;
        $this->notice = null;
        $this->phase = 'teach';
    }

    private function heard(string $text): void
    {
        $this->text = $text;
        $this->heard = true;
        $this->origin = InterviewRepository::ORIGIN_VOICE;
        $this->micState = 'idle';
        $this->inputMode = 'text';
    }

    private function resetTeaching(): void
    {
        $this->reset('mode', 'topicId', 'inputMode', 'micState', 'micError', 'text', 'heard', 'origin', 'lesson', 'testContext');
        $this->resetValidation();
    }
};
?>

<div class="mx-auto w-full max-w-2xl pb-8">
    @switch($phase)
        {{-- Visão geral: o que sabe, o que falta e as duas ações principais --}}
        @case('overview')
            <x-page-header :title="__('Ensine seu assistente')" :subtitle="__('Ele atende seus clientes com o que você ensina aqui')" />

            @if ($notice)
                <div class="mb-4 flex items-start gap-3 rounded-card bg-success-soft p-4 text-sm font-semibold text-ink" role="status">
                    <x-icon name="check-circle" class="size-5 shrink-0 text-success" />
                    <p>{{ $notice }}</p>
                </div>
            @endif

            @unless ($this->hasStarted)
                <x-card class="mb-4 border border-line">
                    <p class="text-lg font-bold text-ink">{{ __('Seu assistente ainda não conhece seu negócio') }}</p>
                    <p class="mt-1 text-muted">{{ __('Vamos conversar um pouquinho? Eu faço perguntas simples e você responde falando, do seu jeito.') }}</p>
                    <x-button :href="route('entrevista')" size="lg" icon="microphone" class="mt-4" block>{{ __('Começar a conversa') }}</x-button>
                </x-card>
            @endunless

            {{-- Quanto ele já sabe --}}
            @php($total = count($this->topics))
            <x-card class="flex flex-col gap-3">
                <p class="text-lg font-bold text-ink">
                    {{ __('Ele já sabe') }} <span class="text-success">{{ __(':answered de :total', ['answered' => $this->knownCount, 'total' => $total]) }}</span> {{ __('coisas') }}
                </p>
                <div class="flex gap-1.5" role="img" aria-label="{{ __(':known de :total assuntos ensinados', ['known' => $this->knownCount, 'total' => $total]) }}">
                    @foreach ($this->topics as $topic)
                        <span @class(['h-3 flex-1 rounded-full', 'bg-success' => $topic['confirmed'], 'bg-line' => ! $topic['confirmed']])></span>
                    @endforeach
                </div>
                <p class="text-sm text-muted">
                    @if ($this->knownCount === $total)
                        {{ __('Ele já sabe tudo o que precisa. Você pode ensinar mais quando quiser.') }}
                    @else
                        {{ __('Quanto mais você ensina, melhor ele atende. Veja abaixo o que está faltando.') }}
                    @endif
                </p>
            </x-card>

            {{-- As duas ações principais --}}
            <div class="mt-4 grid gap-3 sm:grid-cols-2">
                <button type="button" wire:click="teach" class="flex min-h-24 items-center gap-4 rounded-card bg-brand p-4 text-left text-white shadow-card hover:bg-brand-hover">
                    <span class="grid size-14 shrink-0 place-items-center rounded-full bg-white/15"><x-icon name="microphone" class="size-7" /></span>
                    <span>
                        <span class="block text-lg font-bold">{{ __('Ensinar algo novo') }}</span>
                        <span class="block text-sm text-white/80">{{ __('Fale do seu jeito. Eu descubro onde guardar.') }}</span>
                    </span>
                </button>
                <button type="button" wire:click="openTest" class="flex min-h-24 items-center gap-4 rounded-card border border-line bg-surface p-4 text-left text-ink shadow-card hover:bg-brand-soft">
                    <span class="grid size-14 shrink-0 place-items-center rounded-full bg-success-soft text-success"><x-icon name="chat" class="size-7" /></span>
                    <span>
                        <span class="block text-lg font-bold">{{ __('Testar como ele responde') }}</span>
                        <span class="block text-sm text-muted">{{ __('Finja que é um cliente e veja a resposta.') }}</span>
                    </span>
                </button>
            </div>

            {{-- O que falta --}}
            @php($missing = array_filter($this->topics, fn (array $topic): bool => ! $topic['confirmed']))
            @if ($missing !== [])
                <section class="mt-8" aria-labelledby="falta-ensinar">
                    <h2 id="falta-ensinar" class="flex items-center gap-2 text-lg font-bold text-ink">
                        <x-icon name="alert" class="size-5 text-warning" />
                        {{ __('Falta me ensinar (:count)', ['count' => count($missing)]) }}
                    </h2>
                    <p class="mt-1 text-sm text-muted">{{ __('Enquanto você não me ensinar, eu digo ao cliente que vou confirmar com você. Nunca invento.') }}</p>

                    <div class="mt-3 flex flex-col gap-3">
                        @foreach ($missing as $topic)
                            <x-card class="flex items-center gap-4 border-l-4 border-warning" wire:key="falta-{{ $topic['id'] }}">
                                <span class="grid size-12 shrink-0 place-items-center rounded-full bg-warning-soft text-warning-strong"><x-icon :name="$topic['icon']" /></span>
                                <div class="min-w-0 flex-1">
                                    <p class="text-xs font-semibold text-muted">{{ $topic['title'] }}</p>
                                    <p class="font-semibold text-ink">{{ $topic['question'] }}</p>
                                </div>
                                <x-button icon="microphone" wire:click="answer('{{ $topic['id'] }}')" aria-label="{{ __('Responder') }}: {{ $topic['question'] }}">{{ __('Responder') }}</x-button>
                            </x-card>
                        @endforeach
                    </div>
                </section>
            @endif

            {{-- O que já sabe, como exemplo de conversa --}}
            @php($known = array_filter($this->topics, fn (array $topic): bool => $topic['confirmed']))
            @if ($known !== [])
                <section class="mt-8" aria-labelledby="ja-sei" @unless ($examplesReady) wire:init="loadExamples" @endunless>
                    <h2 id="ja-sei" class="flex items-center gap-2 text-lg font-bold text-ink">
                        <x-icon name="check-circle" class="size-5 text-success" />
                        {{ __('O que eu já sei (:count)', ['count' => count($known)]) }}
                    </h2>
                    <p class="mt-1 text-sm text-muted">{{ __('Veja como eu respondo. Se algo estiver errado, toque em “Mudar”.') }}</p>

                    <div class="mt-3 flex flex-col gap-3">
                        @foreach ($known as $topic)
                            <x-card wire:key="sei-{{ $topic['id'] }}">
                                <div class="flex items-center gap-3">
                                    <span class="grid size-10 shrink-0 place-items-center rounded-full bg-success-soft text-success"><x-icon :name="$topic['icon']" class="size-5" /></span>
                                    <h3 class="flex-1 font-bold text-ink">{{ $topic['title'] }}</h3>
                                    <x-button variant="secondary" size="sm" icon="pencil" wire:click="change('{{ $topic['id'] }}')" aria-label="{{ __('Mudar') }}: {{ $topic['title'] }}">{{ __('Mudar') }}</x-button>
                                </div>

                                @if ($topic['reply'] !== null)
                                    <div class="mt-4 flex flex-col gap-2 text-sm">
                                        <p class="text-xs font-semibold text-muted">{{ __('Se um cliente perguntar:') }}</p>
                                        <div class="max-w-[85%] self-end rounded-card rounded-tr-sm bg-brand-soft px-4 py-2 text-ink">{{ $topic['client'] }}</div>
                                        <p class="text-xs font-semibold text-muted">{{ __('Eu respondo:') }}</p>
                                        <div class="flex max-w-[90%] items-start gap-2">
                                            <span class="grid size-7 shrink-0 place-items-center rounded-full bg-brand text-white"><x-icon name="sparkles" class="size-3.5" /></span>
                                            <div class="rounded-card rounded-tl-sm border border-line bg-background px-4 py-2 text-ink">{{ $topic['reply'] }}</div>
                                        </div>
                                    </div>
                                @else
                                    <p class="mt-3 text-sm text-ink">{{ $topic['summary'] }}</p>
                                    <p class="mt-2 flex items-center gap-2 text-xs text-muted">
                                        <x-icon name="arrow-path" class="size-4 animate-spin" />
                                        {{ __('Preparando um exemplo de conversa...') }}
                                    </p>
                                @endif
                            </x-card>
                        @endforeach
                    </div>
                </section>
            @endif

            {{-- Regras ensinadas fora das perguntas --}}
            @if ($this->extras !== [])
                <section class="mt-8" aria-labelledby="outras-regras">
                    <h2 id="outras-regras" class="flex items-center gap-2 text-lg font-bold text-ink">
                        <x-icon name="sparkles" class="size-5 text-brand" />
                        {{ __('Outras coisas que você me ensinou') }}
                    </h2>
                    <x-card :padding="false" class="mt-3 divide-y divide-line">
                        @foreach ($this->extras as $extra)
                            <div class="flex items-center gap-3 p-4" wire:key="regra-{{ $extra['id'] }}">
                                <x-icon name="check" class="size-5 shrink-0 text-success" />
                                <p class="flex-1 text-sm text-ink">{{ $extra['text'] }}</p>
                                <button type="button" wire:click="confirmForget('{{ $extra['id'] }}')" class="grid size-11 shrink-0 place-items-center rounded-full text-muted hover:bg-danger-soft hover:text-danger" aria-label="{{ __('Esquecer') }}: {{ $extra['text'] }}">
                                    <x-icon name="trash" class="size-5" />
                                </button>
                            </div>
                        @endforeach
                    </x-card>
                </section>
            @endif
            @break

        {{-- Ensinar: falar (ou escrever) do seu jeito --}}
        @case('teach')
            <div class="flex min-h-[70vh] flex-col lg:min-h-0">
                <div class="flex items-center gap-2 py-3 lg:pt-8">
                    <button type="button" wire:click="cancel" class="-ml-2 grid size-11 shrink-0 place-items-center rounded-full text-brand hover:bg-brand-soft" aria-label="{{ __('Voltar') }}">
                        <x-icon name="arrow-left" />
                    </button>
                    @if ($this->topic)
                        <span class="flex items-center gap-2 text-sm font-semibold text-muted">
                            <x-icon :name="$this->topic['icon']" class="size-5" />
                            {{ $this->topic['title'] }}
                        </span>
                    @endif
                </div>

                <div class="mt-2 flex items-center gap-2 text-sm font-semibold text-ink">
                    <span class="grid size-8 place-items-center rounded-full bg-brand text-white"><x-icon name="sparkles" class="size-4" /></span>
                    {{ __('Assistente') }}
                </div>

                @switch($mode)
                    @case('answer')
                        <h1 class="mt-3 text-2xl font-bold text-ink">{{ $this->topic['question'] }}</h1>
                        <p class="mt-1 text-muted">{{ $this->topic['hint'] }}</p>
                        @break
                    @case('change')
                        <h1 class="mt-3 text-2xl font-bold text-ink">{{ __('O que mudou?') }}</h1>
                        <p class="mt-1 text-muted">{{ __('Hoje eu respondo:') }} “{{ $this->topic['reply'] ?? $this->topic['summary'] }}”</p>
                        <p class="mt-1 text-muted">{{ __('Fale só o que mudou. Ex.: “Agora também aceito boleto.”') }}</p>
                        @break
                    @case('fix')
                        <h1 class="mt-3 text-2xl font-bold text-ink">{{ __('Como eu devia ter respondido?') }}</h1>
                        <div class="mt-3 flex flex-col gap-2 text-sm">
                            <p class="text-muted">{{ __('O cliente perguntou:') }} <span class="text-ink">“{{ $testContext['client'] ?? '' }}”</span></p>
                            <p class="text-muted">{{ __('Eu respondi:') }} <span class="text-ink">“{{ $testContext['reply'] ?? '' }}”</span></p>
                        </div>
                        <p class="mt-2 text-muted">{{ __('Fale do seu jeito. Ex.: “Diga que no sábado eu também atendo.”') }}</p>
                        @break
                    @default
                        <h1 class="mt-3 text-2xl font-bold text-ink">{{ __('O que você quer me ensinar?') }}</h1>
                        <p class="mt-1 text-muted">{{ __('Fale como se estivesse explicando para um amigo. Ex.: “No sábado eu só trabalho de manhã.”') }}</p>
                @endswitch

                @if ($micError)
                    <div class="mt-6 rounded-card border border-danger/30 bg-danger-soft p-4" role="alert">
                        <div class="flex items-start gap-3">
                            <x-icon name="alert" class="size-5 shrink-0 text-danger" />
                            <div class="text-sm">
                                @if ($micError === 'denied')
                                    <p class="font-semibold text-ink">{{ __('O microfone está bloqueado') }}</p>
                                    <p class="mt-1 text-ink/80">{{ __('Para liberar, toque no cadeado ao lado do endereço do site, permita o microfone e tente de novo. Enquanto isso, você pode escrever.') }}</p>
                                @else
                                    <p class="font-semibold text-ink">{{ __('Não consegui ouvir') }}</p>
                                    <p class="mt-1 text-ink/80">{{ __('Fale um pouco mais perto do celular e tente de novo. Se continuar, escreva.') }}</p>
                                @endif
                            </div>
                        </div>
                    </div>
                @endif

                @if ($inputMode === 'text')
                    <form wire:submit="learn" class="mt-6 flex flex-1 flex-col lg:flex-none" novalidate>
                        <x-textarea :label="$heard ? __('Confira o que eu ouvi') : __('Escreva aqui')" wire:model="text" rows="4" :hint="$heard ? __('Se alguma palavra saiu errada, é só arrumar.') : null" autofocus />

                        <div class="mt-auto flex flex-col gap-3 pt-8 lg:mt-0">
                            <x-button type="submit" size="lg" icon="check" block wire:loading.attr="disabled" wire:target="learn">
                                <span wire:loading.remove wire:target="learn">{{ __('Pronto, pode aprender') }}</span>
                                <span wire:loading wire:target="learn">{{ __('Aprendendo...') }}</span>
                            </x-button>
                            <x-button variant="ghost" icon="microphone" wire:click="useVoice" block>{{ $heard ? __('Falar de novo') : __('Prefiro falar') }}</x-button>
                        </div>
                    </form>
                @else
                    <div class="my-10 flex flex-1 flex-col items-center justify-center lg:flex-none">
                        <x-voice-recorder :state="$micState" :real-voice="$this->usesRealVoice" :simulate="$simulate" :label="__('Toque e fale')" />

                        @if ($micState === 'processing' && ! $this->usesRealVoice)
                            <div wire:key="ouvindo-{{ $mode }}-{{ $topicId }}" x-init="setTimeout(() => $wire.simulateTranscription(), 1500)"></div>
                        @endif
                    </div>

                    <x-button variant="ghost" icon="pencil" wire:click="useTyping" block :disabled="$micState !== 'idle'">{{ __('Prefiro escrever') }}</x-button>
                @endif
            </div>
            @break

        {{-- Conferir o que foi entendido antes de guardar --}}
        @case('preview')
            <div class="flex min-h-[70vh] flex-col pt-8 lg:min-h-0" aria-live="polite">
                @if ($lesson['understood'])
                    <span class="grid size-14 place-items-center rounded-full bg-success-soft text-success"><x-icon name="sparkles" class="size-7" /></span>
                    <h1 class="mt-4 text-2xl font-bold text-ink">{{ $lesson['message'] }}</h1>

                    <x-card class="mt-6">
                        <div class="flex items-center gap-3">
                            <span class="grid size-10 shrink-0 place-items-center rounded-full bg-brand-soft text-brand"><x-icon :name="$this->lessonTopic['icon']" class="size-5" /></span>
                            <p class="font-bold text-ink">{{ $this->lessonTopic['title'] }}</p>
                        </div>
                        <p class="mt-3 text-xs font-semibold text-muted">{{ __('Vou guardar assim:') }}</p>
                        <p class="mt-1 text-ink">{{ $lesson['summary'] }}</p>

                        @if ($lesson['client'] !== '' && $lesson['reply'] !== '')
                            <div class="mt-4 flex flex-col gap-2 border-t border-line pt-4 text-sm">
                                <p class="text-xs font-semibold text-muted">{{ __('Por exemplo, se um cliente perguntar:') }}</p>
                                <div class="max-w-[85%] self-end rounded-card rounded-tr-sm bg-brand-soft px-4 py-2 text-ink">{{ $lesson['client'] }}</div>
                                <p class="text-xs font-semibold text-muted">{{ __('Eu vou responder:') }}</p>
                                <div class="flex max-w-[90%] items-start gap-2">
                                    <span class="grid size-7 shrink-0 place-items-center rounded-full bg-brand text-white"><x-icon name="sparkles" class="size-3.5" /></span>
                                    <div class="rounded-card rounded-tl-sm border border-line bg-background px-4 py-2 text-ink">{{ $lesson['reply'] }}</div>
                                </div>
                            </div>
                        @endif
                    </x-card>

                    <div class="mt-auto flex flex-col gap-3 pt-8 lg:mt-8">
                        <x-button size="lg" icon="check" wire:click="save" block wire:loading.attr="disabled" wire:target="save">
                            <span wire:loading.remove wire:target="save">{{ __('Isso mesmo, pode guardar') }}</span>
                            <span wire:loading wire:target="save">{{ __('Guardando...') }}</span>
                        </x-button>
                        <x-button variant="secondary" icon="arrow-path" wire:click="tryAgain" block>{{ __('Não foi isso, quero falar de novo') }}</x-button>
                    </div>
                @else
                    <span class="grid size-14 place-items-center rounded-full bg-warning-soft text-warning-strong"><x-icon name="question" class="size-7" /></span>
                    <h1 class="mt-4 text-2xl font-bold text-ink">{{ __('Não entendi direito') }}</h1>
                    <p class="mt-2 text-muted">{{ $lesson['message'] }}</p>

                    <div class="mt-auto flex flex-col gap-3 pt-8 lg:mt-8">
                        <x-button size="lg" icon="microphone" wire:click="tryAgain" block>{{ __('Tentar de novo') }}</x-button>
                        <x-button variant="ghost" wire:click="cancel" block>{{ __('Deixar para depois') }}</x-button>
                    </div>
                @endif
            </div>
            @break

        {{-- Teste: o prestador finge ser cliente --}}
        @case('test')
            <div class="flex items-center gap-2 py-3 lg:pt-8">
                <button type="button" wire:click="closeTest" class="-ml-2 grid size-11 shrink-0 place-items-center rounded-full text-brand hover:bg-brand-soft" aria-label="{{ __('Voltar') }}">
                    <x-icon name="arrow-left" />
                </button>
                <div class="min-w-0 flex-1">
                    <h1 class="text-xl font-bold text-ink lg:text-2xl">{{ __('Testar como ele responde') }}</h1>
                    <p class="text-sm text-muted">{{ __('Finja que você é um cliente. Nada é enviado para ninguém.') }}</p>
                </div>
            </div>

            @if ($notice)
                <div class="mt-2 flex items-start gap-3 rounded-card bg-success-soft p-4 text-sm font-semibold text-ink" role="status">
                    <x-icon name="check-circle" class="size-5 shrink-0 text-success" />
                    <p>{{ $notice }}</p>
                </div>
            @endif

            <div class="mt-4 flex flex-col gap-3" aria-live="polite">
                @forelse ($chat as $index => $message)
                    @if ($message['from'] === 'client')
                        <div class="max-w-[85%] self-end rounded-card rounded-tr-sm bg-brand px-4 py-3 text-sm text-white" wire:key="teste-{{ $index }}">
                            <span class="sr-only">{{ __('Você (como cliente):') }} </span>{{ $message['text'] }}
                        </div>
                    @else
                        <div class="flex max-w-[90%] flex-col gap-1 self-start" wire:key="teste-{{ $index }}">
                            <div class="flex items-start gap-2">
                                <span class="grid size-8 shrink-0 place-items-center rounded-full bg-brand text-white"><x-icon name="sparkles" class="size-4" /></span>
                                <div class="rounded-card rounded-tl-sm bg-surface px-4 py-3 text-sm text-ink shadow-card">
                                    <span class="sr-only">{{ __('Assistente') }}: </span>{{ $message['text'] }}
                                </div>
                            </div>
                            @if (($message['action'] ?? null) === \App\Support\Ai\ConversationAssistant::ACTION_HUMAN)
                                <p class="ml-10 flex items-start gap-1.5 rounded-control bg-warning-soft px-3 py-2 text-xs text-ink">
                                    <x-icon name="bell" class="size-4 shrink-0 text-warning-strong" />
                                    <span>{{ __('Nesta hora eu chamo você.') }} {{ $message['reason'] ?? '' }}</span>
                                </p>
                            @endif
                            <button type="button" wire:click="fix({{ $index }})" class="ml-10 self-start rounded-control px-2 py-1 text-xs font-semibold text-brand underline hover:bg-brand-soft">
                                {{ __('Não é assim que eu responderia') }}
                            </button>
                        </div>
                    @endif
                @empty
                    <p class="text-sm font-semibold text-muted">{{ __('Toque numa pergunta ou escreva a sua:') }}</p>
                    <div class="flex flex-wrap gap-2">
                        @foreach ($this->suggestions as $index => $suggestion)
                            <button type="button" wire:click="askSuggestion({{ $index }})" class="min-h-11 rounded-full border border-line bg-surface px-4 text-sm text-ink hover:bg-brand-soft" wire:loading.attr="disabled">
                                {{ $suggestion }}
                            </button>
                        @endforeach
                    </div>
                @endforelse

                <p class="flex items-center gap-2 text-sm text-muted" wire:loading.flex wire:target="sendTest, askSuggestion">
                    <x-icon name="arrow-path" class="size-4 animate-spin" />
                    {{ __('Pensando na resposta...') }}
                </p>
            </div>

            <form wire:submit="sendTest" class="mt-6 flex items-end gap-2" novalidate>
                <div class="flex-1">
                    <x-input :label="__('Sua mensagem como cliente')" wire:model="testMessage" :placeholder="__('Ex.: Vocês atendem domingo?')" />
                </div>
                <x-button type="submit" icon="send" class="mb-px" wire:loading.attr="disabled" wire:target="sendTest">{{ __('Enviar') }}</x-button>
            </form>

            @if ($chat !== [])
                <x-button variant="ghost" icon="arrow-path" wire:click="clearTest" class="mt-3" block>{{ __('Começar outra conversa') }}</x-button>
            @endif
            @break
    @endswitch

    <x-modal
        name="esquecer-regra"
        :title="__('Esquecer esta regra?')"
        :description="__('Eu deixo de usar isso nos atendimentos. Você pode me ensinar de novo quando quiser.')"
        :confirm-label="__('Esquecer')"
        confirm-action="forget"
        variant="danger"
        icon="trash"
    />
</div>
