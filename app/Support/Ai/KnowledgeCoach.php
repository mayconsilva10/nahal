<?php

namespace App\Support\Ai;

use App\Support\Demo\AssistantSettingsRepository;
use App\Support\Demo\BusinessRepository;
use App\Support\Demo\InterviewRepository;
use App\Support\Demo\InterviewScript;
use App\Support\Demo\ProductRepository;
use App\Support\Demo\ServiceRepository;
use App\Support\Localization;
use Illuminate\Support\Str;

/**
 * Tela "Ensine seu assistente": mostra o que o assistente sabe como exemplos de conversa, aprende o que o
 * prestador fala do jeito dele (descobrindo sozinho o assunto) e responde no teste como se fosse um cliente real.
 *
 * Usa a IA configurada; sem ela (ou se ela falhar), cai para regras simples, para a tela nunca travar.
 */
class KnowledgeCoach
{
    /**
     * Assunto de uma regra que não se encaixa em nenhuma pergunta do roteiro.
     */
    public const TOPIC_EXTRA = 'extra';

    public const SAMPLE_EXTRA = 'Não trabalho em feriados.';

    /**
     * Como os exemplos devem soar. Muda junto com EXAMPLES_VERSION quando as instruções mudam.
     */
    private const WRITING_STYLE = 'As respostas do assistente falam como o próprio negócio, em primeira pessoa ("eu" ou "a gente"), nunca falam do prestador em terceira pessoa '
        .'e vão direto ao que o cliente perguntou, sem começar com cumprimento (a não ser que o cliente só tenha cumprimentado). ';

    /**
     * Versão das instruções dos exemplos: exemplos guardados com outra versão são gerados de novo.
     */
    private const EXAMPLES_VERSION = 2;

    private const SUMMARY_LIMIT = 180;

    private const REPLY_LIMIT = 300;

    /**
     * Palavras que ligam a pergunta de um cliente a um assunto no teste sem IA (na ordem em que são conferidas).
     */
    private const TOPIC_KEYWORDS = [
        InterviewScript::ONBOARDING => ['desconto', 'mais barato', 'abaixa', 'abaixar', 'faz por', 'descuento', 'más barato', 'rebaja'],
        'emergency' => ['urgente', 'emergência', 'emergencia', 'agora', 'noite', 'madrugada', 'ahora', 'noche'],
        'payment' => ['cartão', 'cartao', 'pix', 'pagamento', 'pagar', 'parcela', 'dinheiro', 'boleto', 'tarjeta', 'pago', 'efectivo', 'transferencia', 'cuotas'],
        'pricing' => ['quanto', 'preço', 'preco', 'valor', 'custa', 'orçamento', 'orcamento', 'cuánto', 'cuanto', 'precio', 'cuesta', 'presupuesto'],
        'warranty' => ['garantia', 'cancelar', 'cancelamento', 'garantía', 'cancelación'],
        'products' => ['vende', 'vendem', 'peça', 'peca', 'peças', 'pecas', 'produto', 'suporte', 'venden', 'repuesto', 'repuestos', 'producto', 'soporte'],
        'hours' => ['horário', 'horario', 'que horas', 'sábado', 'sabado', 'domingo', 'feriado', 'abre', 'fecha', 'qué hora', 'abren', 'cierran'],
        'region' => ['bairro', 'cidade', 'região', 'regiao', 'longe', 'deslocamento', 'atende em', 'atendem em', 'barrio', 'ciudad', 'zona', 'lejos', 'traslado', 'atienden en'],
        'services' => ['serviço', 'servico', 'fazem', 'faz o quê', 'trabalham com', 'trabalha com', 'servicio', 'hacen', 'trabajan con'],
    ];

    public function __construct(
        private AiProvider $ai,
        private InterviewScript $script,
        private InterviewRepository $interviews,
        private InterviewAssistant $interviewAssistant,
        private ConversationAssistant $conversations,
        private BusinessKnowledge $knowledge,
        private BusinessRepository $business,
        private ServiceRepository $services,
        private ProductRepository $products,
        private AssistantSettingsRepository $settings,
    ) {}

    public function isEnabled(): bool
    {
        return $this->ai->isConfigured();
    }

    /**
     * Assuntos do roteiro com a situação e o exemplo de conversa de cada um.
     *
     * Sem $withFallback, assuntos confirmados cujo exemplo ainda não foi gerado pela IA vêm com client/reply nulos
     * (a tela mostra "preparando" e pede os exemplos em seguida).
     *
     * @return list<array{id: string, icon: string, title: string, question: string, hint: string, confirmed: bool, summary: string, client: ?string, reply: ?string}>
     */
    public function topics(bool $withFallback = true): array
    {
        $state = $this->interviews->state();
        $presentation = $this->script->presentation();
        $topics = [];

        foreach ($this->script->questions() as $id => $question) {
            if (! $this->script->shouldAsk($id, $state['answers'])) {
                continue;
            }

            $answer = $state['answers'][$id] ?? null;
            $confirmed = ($answer['status'] ?? null) === InterviewScript::STATUS_CONFIRMED;
            $example = $confirmed ? $this->cachedExample($id, $answer['summary'], $state['examples']) : null;

            if ($confirmed && $example === null && ($withFallback || ! $this->isEnabled())) {
                $example = $this->fallbackExample($id, $answer['summary']);
            }

            $topics[] = [
                'id' => $id,
                'icon' => $presentation[$id]['icon'],
                'title' => $presentation[$id]['title'],
                'question' => $question['question'],
                'hint' => $question['hint'],
                'confirmed' => $confirmed,
                'summary' => $confirmed ? $answer['summary'] : '',
                'client' => $example['client'] ?? null,
                'reply' => $example['reply'] ?? null,
            ];
        }

        return $topics;
    }

    /**
     * Gera de uma vez, pela IA, os exemplos de conversa que faltam (ou ficaram velhos) e os guarda.
     * Antes, adapta as perguntas ao ramo do negócio, se ainda não foram adaptadas.
     */
    public function prepareExamples(): void
    {
        if (! $this->isEnabled()) {
            return;
        }

        $this->interviewAssistant->prepareQuestions($this->interviews->state()['answers']);

        $missing = array_filter($this->topics(withFallback: false), fn (array $topic): bool => $topic['confirmed'] && $topic['reply'] === null);

        if ($missing === []) {
            return;
        }

        $list = implode("\n", array_map(fn (array $topic): string => "- [{$topic['id']}] {$topic['title']}: {$topic['summary']}", $missing));

        try {
            $result = $this->ai->generateJson(
                'Você mostra a um pequeno prestador de serviços, com pouca familiaridade com tecnologia, como o assistente de WhatsApp dele vai atender os clientes. '
                    .'Para cada assunto da lista, escreva "client": uma pergunta curta e comum que um cliente faria pelo WhatsApp sobre esse assunto, '
                    .'e "reply": a resposta que o assistente daria, usando somente a informação do assunto e o resto do que o prestador ensinou. '
                    .'A resposta segue o jeito de falar do prestador, tem 1 ou 2 frases, sem markdown, e nunca inventa preço, prazo, horário ou condição. '
                    .'Se o assunto diz que algo só o prestador decide, a resposta diz com simpatia que vai confirmar com o responsável. '
                    .'Devolva um item por assunto, com o mesmo "id". '.self::WRITING_STYLE,
                $this->currentKnowledge()."\n\n## Assuntos\n".$list,
                [
                    'type' => 'object',
                    'properties' => [
                        'items' => [
                            'type' => 'array',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'id' => ['type' => 'string'],
                                    'client' => ['type' => 'string'],
                                    'reply' => ['type' => 'string'],
                                ],
                                'required' => ['id', 'client', 'reply'],
                            ],
                        ],
                    ],
                    'required' => ['items'],
                ],
            );
        } catch (AiRequestFailed $exception) {
            report($exception);

            return;
        }

        $summaries = array_column($missing, 'summary', 'id');
        $examples = [];

        foreach ($result['items'] ?? [] as $item) {
            $id = is_array($item) ? ($item['id'] ?? null) : null;
            $client = is_array($item) ? trim((string) ($item['client'] ?? '')) : '';
            $reply = is_array($item) ? trim((string) ($item['reply'] ?? '')) : '';

            if (is_string($id) && isset($summaries[$id]) && $client !== '' && $reply !== '') {
                $examples[$id] = ['summary' => $summaries[$id], 'client' => Str::limit($client, self::REPLY_LIMIT), 'reply' => Str::limit($reply, self::REPLY_LIMIT), 'version' => self::EXAMPLES_VERSION, 'locale' => Localization::assistantLocale()];
            }
        }

        if ($examples !== []) {
            $this->interviews->saveExamples($examples);
        }
    }

    /**
     * Entende o que o prestador quer ensinar e mostra, antes de guardar, como o assistente vai usar isso.
     *
     * @param  string|null  $topicId  assunto escolhido na tela (responder uma pergunta ou mudar o que já sabe); nulo = a IA descobre
     * @param  array{client: string, reply: string}|null  $testContext  pergunta e resposta do teste que o prestador quer corrigir
     * @return array{understood: bool, topic: string, summary: string, client: string, reply: string, message: string}
     */
    public function learn(string $text, ?string $topicId = null, ?array $testContext = null): array
    {
        $text = trim($text);
        $fallback = $this->fallbackLesson($text, $topicId, $testContext);

        if (! $this->isEnabled()) {
            return $fallback;
        }

        $answers = $this->interviews->state()['answers'];
        $questions = $this->script->questions();
        $presentation = $this->script->presentation();
        $topics = [];

        foreach ($questions as $id => $question) {
            $current = ($answers[$id]['status'] ?? null) === InterviewScript::STATUS_CONFIRMED ? $answers[$id]['summary'] : '(sem informação)';
            $topics[] = "- [{$id}] {$presentation[$id]['title']} ({$question['label']}): {$current}";
        }

        $prompt = $this->currentKnowledge()."\n\n## Assuntos (id, nome e o que o assistente sabe hoje)\n".implode("\n", $topics)."\n\n";

        if ($topicId !== null && isset($questions[$topicId])) {
            $prompt .= "O prestador tocou no assunto [{$topicId}] {$presentation[$topicId]['title']} para ensinar sobre ele.\n";
        }

        if ($testContext !== null) {
            $prompt .= "Num teste, o cliente perguntou: \"{$testContext['client']}\" e o assistente respondeu: \"{$testContext['reply']}\". "
                ."O prestador não gostou e explicou como deveria ser.\n";
        }

        $prompt .= 'Fala do prestador: "'.$text.'"';

        try {
            $result = $this->ai->generateJson(
                'Você ajuda um pequeno prestador de serviços, com pouca familiaridade com tecnologia, a ensinar o assistente de WhatsApp dele. '
                    .'Ele acabou de falar, do jeito dele, algo que o assistente deve saber. Descubra a que assunto isso se refere e atualize o que o assistente sabe. Devolva: '
                    .'"understood": false se a fala estiver vazia, sem sentido, não ensinar nada sobre o negócio ou for só dúvida ("não sei", "depois vejo"); '
                    .'"topic": o id do assunto da lista a que a fala se refere, ou "'.self::TOPIC_EXTRA.'" quando não se encaixa em nenhum (ex.: "não trabalho em feriado" se encaixa em horário; "levo minhas próprias ferramentas" é extra); '
                    .'"summary": para um assunto da lista, como ele fica COMPLETO depois da fala: junte o que já se sabia com o que foi dito agora e, quando o novo contradiz o antigo, vale o novo; '
                    .'para "'.self::TOPIC_EXTRA.'", a regra em si. Uma frase curta, na terceira pessoa, até 180 caracteres (no assunto "'.InterviewScript::ONBOARDING.'", que reúne as regras de como o assistente trabalha, até 500), sem acrescentar nada que não foi dito; '
                    .'"client": uma pergunta curta que um cliente faria pelo WhatsApp em que essa informação é usada; '
                    .'"reply": a resposta que o assistente daria a essa pergunta já com o que aprendeu (1 ou 2 frases, no jeito de falar do prestador, sem markdown, sem inventar); '
                    .'"message": uma frase curta e simpática, em primeira pessoa, dizendo ao prestador o que você aprendeu (ex.: "Entendi! Agora vou dizer que você também aceita boleto."). '
                    .'Se não entendeu, "message" pede com gentileza para explicar de outro jeito e dá um exemplo do que ele pode falar. '.self::WRITING_STYLE,
                $prompt,
                [
                    'type' => 'object',
                    'properties' => [
                        'understood' => ['type' => 'boolean'],
                        'topic' => ['type' => 'string'],
                        'summary' => ['type' => 'string'],
                        'client' => ['type' => 'string'],
                        'reply' => ['type' => 'string'],
                        'message' => ['type' => 'string'],
                    ],
                    'required' => ['understood', 'topic', 'summary', 'client', 'reply', 'message'],
                ],
            );
        } catch (AiRequestFailed $exception) {
            report($exception);

            return $fallback;
        }

        $topic = (string) ($result['topic'] ?? '');
        $topic = isset($questions[$topic]) ? $topic : self::TOPIC_EXTRA;
        $summary = Str::limit(trim((string) ($result['summary'] ?? '')), $topic === self::TOPIC_EXTRA ? self::SUMMARY_LIMIT : $this->script->summaryLimit($topic));
        $message = trim((string) ($result['message'] ?? ''));
        $understood = ($result['understood'] ?? false) === true && $summary !== '';

        return [
            'understood' => $understood,
            'topic' => $topic,
            'summary' => $understood ? $summary : '',
            'client' => Str::limit(trim((string) ($result['client'] ?? '')), self::REPLY_LIMIT),
            'reply' => Str::limit(trim((string) ($result['reply'] ?? '')), self::REPLY_LIMIT),
            'message' => $message !== '' ? $message : ($understood ? __('Entendi! Já sei como usar isso.') : $this->notUnderstoodMessage()),
        ];
    }

    /**
     * Guarda o que foi aprendido e atualiza o guia de atendimento (quando a entrevista já foi concluída).
     *
     * @param  array{understood: bool, topic: string, summary: string, client: string, reply: string, message: string}  $lesson
     */
    public function save(array $lesson, string $text, string $origin): void
    {
        if (! $lesson['understood']) {
            return;
        }

        if ($lesson['topic'] === self::TOPIC_EXTRA) {
            $this->interviews->addExtra($lesson['summary'], $origin);
            $this->refreshGuide();

            return;
        }

        $state = $this->interviews->state();
        $answers = $state['answers'];
        $previous = ($answers[$lesson['topic']]['status'] ?? null) === InterviewScript::STATUS_CONFIRMED
            ? rtrim($answers[$lesson['topic']]['answer'])
            : '';
        $text = trim($text);

        $answers[$lesson['topic']] = [
            'answer' => $previous === '' ? $text : (preg_match('/[.!?]$/u', $previous) ? $previous : $previous.'.').' '.$text,
            'summary' => $lesson['summary'],
            'status' => InterviewScript::STATUS_CONFIRMED,
            'reply' => $lesson['message'],
            'origin' => $origin,
        ];

        $this->interviews->save($state['question'], $answers);

        if ($lesson['client'] !== '' && $lesson['reply'] !== '') {
            $this->interviews->saveExamples([$lesson['topic'] => ['summary' => $lesson['summary'], 'client' => $lesson['client'], 'reply' => $lesson['reply'], 'version' => self::EXAMPLES_VERSION, 'locale' => Localization::assistantLocale()]]);
        }

        $this->refreshGuide();
    }

    /**
     * Apaga uma regra extra e atualiza o guia de atendimento.
     */
    public function forgetExtra(string $id): void
    {
        $this->interviews->removeExtra($id);
        $this->refreshGuide();
    }

    /**
     * Responde no teste como se o prestador fosse um cliente (nada é enviado pelo WhatsApp).
     *
     * @param  list<array{from: string, text: string}>  $chat  mensagens do teste; "client" ou "assistant"
     * @return array{action: string, reply: string, reason: string}
     */
    public function answerAsClient(array $chat): array
    {
        if ($this->isEnabled()) {
            $lines = ['## Conversa de teste (mais antigas primeiro)'];

            foreach ($chat as $message) {
                $lines[] = ($message['from'] === 'client' ? 'Cliente' : 'Assistente').": {$message['text']}";
            }

            $lines[] = '';
            $lines[] = 'Hoje é '.Localization::now()->translatedFormat('l, d/m/Y H:i').'. Escreva a próxima resposta para o cliente.';

            try {
                $result = $this->conversations->draftReply($this->currentKnowledge(), implode("\n", $lines));

                if ($result['reply'] !== '') {
                    return $result;
                }
            } catch (AiRequestFailed $exception) {
                report($exception);
            }
        }

        $last = collect($chat)->last(fn (array $message): bool => $message['from'] === 'client');

        return $this->fallbackAnswer((string) ($last['text'] ?? ''));
    }

    /**
     * Transcreve a fala do prestador. Nulo quando não há IA ou ela não entendeu o áudio.
     */
    public function transcribe(string $audio, string $mimeType): ?string
    {
        if (! $this->isEnabled()) {
            return null;
        }

        try {
            $text = $this->ai->transcribe($audio, $mimeType, 'O que você quer ensinar ao assistente sobre o seu negócio?');
        } catch (AiRequestFailed $exception) {
            report($exception);

            return null;
        }

        $text = Str::limit(trim($text), 500, '');

        return $text !== '' ? $text : null;
    }

    /**
     * Fala de exemplo usada na transcrição simulada da demonstração.
     */
    public function sampleSpeech(?string $topicId): string
    {
        return $topicId !== null ? ($this->script->questions()[$topicId]['sample'] ?? __(self::SAMPLE_EXTRA, [], Localization::assistantLocale())) : __(self::SAMPLE_EXTRA, [], Localization::assistantLocale());
    }

    private function currentKnowledge(): string
    {
        return $this->knowledge->forCurrentBusiness($this->business, $this->interviews, $this->services, $this->products, $this->settings);
    }

    /**
     * Com a entrevista concluída, o guia que orienta o atendimento é refeito com o que mudou.
     */
    private function refreshGuide(): void
    {
        $state = $this->interviews->state();

        if (! $state['completed']) {
            return;
        }

        $this->interviews->complete($state['answers'], $this->interviewAssistant->serviceGuide($state['answers'], $state['extras']));
    }

    /**
     * Exemplo guardado vale enquanto o resumo, a versão das instruções e o idioma do assistente forem os mesmos.
     *
     * @param  array<string, array{summary: string, client: string, reply: string, version?: int, locale?: string}>  $examples
     * @return array{client: string, reply: string}|null
     */
    private function cachedExample(string $id, string $summary, array $examples): ?array
    {
        $example = $examples[$id] ?? null;

        $isCurrent = $example !== null && $example['summary'] === $summary && ($example['version'] ?? 1) === self::EXAMPLES_VERSION
            && ($example['locale'] ?? Localization::defaultLocale()) === Localization::assistantLocale();

        return $isCurrent ? ['client' => $example['client'], 'reply' => $example['reply']] : null;
    }

    /**
     * Exemplo sem IA: a pergunta típica do assunto e, como resposta, a fala de exemplo (se o resumo é o da demonstração)
     * ou o próprio resumo.
     *
     * @return array{client: string, reply: string}
     */
    private function fallbackExample(string $id, string $summary): array
    {
        $presentation = $this->script->presentation()[$id];
        $question = $this->script->questions()[$id];

        return [
            'client' => $presentation['client_question'],
            'reply' => $summary === $question['sample_summary'] ? $presentation['sample_reply'] : $summary,
        ];
    }

    /**
     * Aprendizado sem IA: com assunto escolhido, usa as regras simples da entrevista; sem assunto, vira regra extra.
     *
     * @param  array{client: string, reply: string}|null  $testContext
     * @return array{understood: bool, topic: string, summary: string, client: string, reply: string, message: string}
     */
    private function fallbackLesson(string $text, ?string $topicId, ?array $testContext): array
    {
        if ($topicId !== null && isset($this->script->questions()[$topicId])) {
            $interpretation = $this->script->interpret($topicId, $text);
            $understood = $interpretation['status'] === InterviewScript::STATUS_CONFIRMED;
            $example = $understood ? $this->fallbackExample($topicId, $interpretation['summary']) : ['client' => '', 'reply' => ''];

            return [
                'understood' => $understood,
                'topic' => $topicId,
                'summary' => $interpretation['summary'],
                'client' => $example['client'],
                'reply' => $example['reply'],
                'message' => $understood ? __('Entendi! A partir de agora vou responder assim.') : $interpretation['reply'],
            ];
        }

        $understood = mb_strlen($text) >= 3;

        return [
            'understood' => $understood,
            'topic' => self::TOPIC_EXTRA,
            'summary' => $understood ? Str::ucfirst(Str::limit($text, self::SUMMARY_LIMIT)) : '',
            'client' => $testContext['client'] ?? '',
            'reply' => '',
            'message' => $understood ? __('Anotei! Vou seguir essa regra nos atendimentos.') : $this->notUnderstoodMessage(),
        ];
    }

    /**
     * Resposta do teste sem IA: procura o assunto pelas palavras da pergunta e usa o exemplo dele.
     *
     * @return array{action: string, reply: string, reason: string}
     */
    private function fallbackAnswer(string $question): array
    {
        $locale = Localization::assistantLocale();
        $owner = $this->business->profile()['owner_first_name'] ?: __('o responsável', [], $locale);
        $waiting = __('Vou confirmar com :owner e já te respondo, tudo bem?', ['owner' => $owner], $locale);
        $text = mb_strtolower($question);
        $topics = collect($this->topics())->keyBy('id');

        foreach (self::TOPIC_KEYWORDS as $id => $keywords) {
            if (! $this->mentionsAny($text, $keywords)) {
                continue;
            }

            if ($id === InterviewScript::ONBOARDING) {
                return ['action' => ConversationAssistant::ACTION_HUMAN, 'reply' => $waiting, 'reason' => __('Desconto e preço final só você decide.')];
            }

            $topic = $topics->get($id);

            if ($topic !== null && $topic['confirmed'] && $topic['reply'] !== null) {
                return ['action' => ConversationAssistant::ACTION_REPLY, 'reply' => $topic['reply'], 'reason' => __('Usei o que você me ensinou em “:title”.', ['title' => $topic['title']])];
            }

            if ($topic !== null) {
                return ['action' => ConversationAssistant::ACTION_HUMAN, 'reply' => $waiting, 'reason' => __('Você ainda não me ensinou sobre “:title”.', ['title' => $topic['title']])];
            }
        }

        return ['action' => ConversationAssistant::ACTION_HUMAN, 'reply' => $waiting, 'reason' => __('Ainda não sei responder isso.')];
    }

    /**
     * Se o texto contém alguma das palavras ou expressões inteiras ("oi" não casa com "oito").
     *
     * @param  list<string>  $keywords
     */
    private function mentionsAny(string $text, array $keywords): bool
    {
        foreach ($keywords as $keyword) {
            if (preg_match('/(?<!\p{L})'.preg_quote($keyword, '/').'(?!\p{L})/u', $text) === 1) {
                return true;
            }
        }

        return false;
    }

    private function notUnderstoodMessage(): string
    {
        return __('Não entendi direito. Pode falar de outro jeito? Por exemplo: “No sábado eu trabalho até o meio-dia.”');
    }
}
