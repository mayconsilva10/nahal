<?php

namespace App\Support\Ai;

use App\Support\Demo\BusinessRepository;
use App\Support\Demo\InterviewRepository;
use App\Support\Demo\InterviewScript;
use App\Support\Localization;
use Illuminate\Support\Str;

/**
 * Inteligência da entrevista (§8): entende as respostas do prestador, transcreve a fala e monta
 * o guia de como o assistente deve atender os clientes do negócio.
 *
 * Usa o provedor de IA configurado. Sem provedor (ou se ele falhar), cai para as regras simples
 * do InterviewScript, para que a entrevista nunca trave.
 */
class InterviewAssistant
{
    public const SOURCE_AI = 'ai';

    public const SOURCE_RULES = 'rules';

    /**
     * Formas de alterar um item já ensinado.
     */
    public const MODE_CORRECT = 'correct';

    public const MODE_COMPLEMENT = 'complement';

    /**
     * Muda quando o pedido de adaptação muda, para refazer as perguntas já adaptadas com a regra antiga.
     */
    private const ADAPTATION_VERSION = 3;

    public function __construct(
        private AiProvider $ai,
        private InterviewScript $script,
        private BusinessRepository $business,
        private InterviewRepository $interviews,
    ) {}

    /**
     * Indica se há uma IA real disponível.
     */
    public function isEnabled(): bool
    {
        return $this->ai->isConfigured();
    }

    public function providerName(): string
    {
        return $this->ai->name();
    }

    /**
     * Entende a resposta: o que foi compreendido, se ficou confirmado ou pendente e a fala do assistente.
     *
     * @param  array<string, array{answer: string, summary: string, status: string, reply: string, origin: string}>  $answers
     * @param  string|null  $questionText  pergunta como foi feita na tela (adaptada ao ramo), quando diferente da padrão
     * @return array{summary: string, status: string, reply: string}
     */
    public function interpret(string $questionId, string $answer, array $answers = [], ?string $questionText = null): array
    {
        $fallback = $this->script->interpret($questionId, $answer);

        if (! $this->isEnabled()) {
            return $fallback;
        }

        $question = $this->script->questions()[$questionId];
        $asked = $questionText ?? $question['question'];

        try {
            $result = $this->ai->generateJson(
                $this->interviewerInstructions(),
                $this->businessContext($answers)."\n\n"
                    ."Pergunta feita: {$asked}\n"
                    ."Tema: {$question['label']}\n"
                    .($questionId === InterviewScript::ONBOARDING
                        ? 'Esta é a pergunta final, em que o prestador ensina o assistente como a um funcionário novo. '
                            .'No "summary", liste todas as regras que ele deu, em frases curtas separadas por ponto (até 500 caracteres no total).'."\n"
                        : '')
                    .'Resposta do prestador: "'.trim($answer).'"',
                [
                    'type' => 'object',
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => [InterviewScript::STATUS_CONFIRMED, InterviewScript::STATUS_PENDING]],
                        'summary' => ['type' => 'string'],
                        'reply' => ['type' => 'string'],
                    ],
                    'required' => ['status', 'summary', 'reply'],
                ],
            );
        } catch (AiRequestFailed $exception) {
            report($exception);

            return $fallback;
        }

        $status = ($result['status'] ?? null) === InterviewScript::STATUS_CONFIRMED
            ? InterviewScript::STATUS_CONFIRMED
            : InterviewScript::STATUS_PENDING;
        $summary = trim((string) ($result['summary'] ?? ''));
        $reply = trim((string) ($result['reply'] ?? ''));

        if ($status === InterviewScript::STATUS_CONFIRMED && $summary === '') {
            $status = InterviewScript::STATUS_PENDING;
        }

        return [
            'summary' => $status === InterviewScript::STATUS_CONFIRMED ? Str::limit($summary, $this->script->summaryLimit($questionId)) : '',
            'status' => $status,
            'reply' => $reply !== '' ? $reply : $fallback['reply'],
        ];
    }

    /**
     * Com IA, garante que as 10 perguntas sobre o ramo estejam montadas para o negócio. Refaz só quando muda a base:
     * o ramo do cadastro ou o que o prestador contou sobre os serviços que faz. Assuntos já respondidos são mantidos.
     *
     * @param  array<string, array{answer: string, summary: string, status: string, reply: string, origin: string}>  $answers
     */
    public function prepareQuestions(array $answers): void
    {
        if (! $this->isEnabled()) {
            return;
        }

        $services = ($answers['services']['status'] ?? null) === InterviewScript::STATUS_CONFIRMED
            ? $answers['services']['summary']
            : '';
        // O idioma entra na base: se o assistente mudar de idioma, as perguntas são refeitas no novo idioma.
        $basis = md5(self::ADAPTATION_VERSION.'|'.Localization::assistantLocale().'|'.$this->business->profile()['activity'].'|'.$services);

        if ($this->interviews->adaptedQuestions()['basis'] === $basis) {
            return;
        }

        $generated = $this->generateQuestions($answers);

        // Mesmo sem resultado, a base fica gravada: a IA não é chamada de novo a cada tela.
        $this->interviews->saveAdaptedQuestions($basis, $generated !== [] ? $generated : $this->interviews->adaptedQuestions()['questions']);
    }

    /**
     * Monta, pela IA, as 10 perguntas sobre o ramo do negócio, na ordem em que serão feitas.
     *
     * Parte dos assuntos padrão: reescreve cada um com os termos do ramo e troca os que não fazem sentido por assuntos
     * próprios do ramo. Serviços, preço, horário e pagamento sempre ficam, e assuntos já respondidos nunca saem.
     * Devolve vazio sem IA (ou se ela falhar): valem as perguntas atuais.
     *
     * @param  array<string, array{answer: string, summary: string, status: string, reply: string, origin: string}>  $answers
     * @return array<string, array{title: string, label: string, section: string, question: string, hint: string, client_question: string}>
     */
    public function generateQuestions(array $answers = []): array
    {
        if (! $this->isEnabled()) {
            return [];
        }

        $defaults = $this->script->defaultQuestions();
        $current = $this->script->businessQuestions();
        $answered = array_values(array_filter(array_keys($current), fn (string $id): bool => isset($answers[$id])));
        $sections = $this->script->sections();
        $topics = [];

        foreach ($defaults as $id => $question) {
            $topics[] = "- [{$id}] {$question['label']}: \"{$question['question']}\"";
        }

        $locked = array_map(fn (string $id): string => "- [{$id}] {$current[$id]['label']}", $answered);

        try {
            $result = $this->ai->generateJson(
                'Você prepara a entrevista em que um pequeno prestador de serviços ensina o assistente de atendimento dele pelo WhatsApp, '
                    .'como quem treina um funcionário novo. Monte exatamente '.InterviewScript::BUSINESS_QUESTION_COUNT.' perguntas sobre o trabalho deste negócio, '
                    .'na ordem em que devem ser feitas, para o assistente conseguir responder os clientes desse ramo. '
                    .'Parta dos assuntos padrão (escritos para serviços técnicos feitos na casa do cliente): reescreva cada um com os termos que esse profissional usa '
                    .'(por exemplo, para um advogado: "honorários" em vez de "orçamento", "atendimento presencial ou online" em vez de "taxa de deslocamento") '
                    .'e troque os assuntos que não fazem sentido no ramo por assuntos importantes desse ramo que os clientes costumam perguntar '
                    .'(por exemplo, para um advogado: documentos necessários para a primeira consulta, andamento do processo). '
                    .'Regras: a primeira pergunta é sempre o id "services"; os ids '.implode(', ', array_map(fn (string $id): string => '"'.$id.'"', InterviewScript::REQUIRED_TOPICS)).' sempre aparecem; '
                    .'um assunto padrão mantido usa o mesmo id; um assunto novo ganha um id curto em inglês, em minúsculas e com "_" (ex.: "documents"); '
                    .'os assuntos já respondidos precisam continuar, com o mesmo id; não pergunte sobre o jeito de falar nem sobre o que o assistente pode fazer sozinho '
                    .'(isso fica para uma pergunta final separada). '
                    .'Para cada pergunta devolva: "id"; "title" (nome curto do assunto, de 1 a 3 palavras); "label" (nome do item no perfil do negócio); '
                    .'"section" ('.implode(', ', array_map(fn (string $key, string $title): string => "\"{$key}\" = {$title}", array_keys($sections), $sections)).'); '
                    .'"question" (curta, direta, em linguagem simples, que uma pessoa sem estudo entenda); '
                    .'"hint" (um exemplo curto de resposta típica desse ramo, começando com "Ex.:", sem termos em inglês); '
                    .'"client_question" (uma pergunta curta que um cliente faria pelo WhatsApp sobre esse assunto). '
                    .'Nunca invente fatos sobre o negócio.',
                $this->businessContext($answers)."\n\nAssuntos padrão:\n".implode("\n", $topics)
                    .($locked !== [] ? "\n\nAssuntos já respondidos (mantenha):\n".implode("\n", $locked) : ''),
                [
                    'type' => 'object',
                    'properties' => [
                        'questions' => [
                            'type' => 'array',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'id' => ['type' => 'string'],
                                    'title' => ['type' => 'string'],
                                    'label' => ['type' => 'string'],
                                    'section' => ['type' => 'string', 'enum' => array_keys($sections)],
                                    'question' => ['type' => 'string'],
                                    'hint' => ['type' => 'string'],
                                    'client_question' => ['type' => 'string'],
                                ],
                                'required' => ['id', 'title', 'label', 'section', 'question', 'hint', 'client_question'],
                            ],
                        ],
                    ],
                    'required' => ['questions'],
                ],
            );
        } catch (AiRequestFailed $exception) {
            report($exception);

            return [];
        }

        return $this->validQuestionSet(is_array($result['questions'] ?? null) ? $result['questions'] : [], $current, $answered);
    }

    /**
     * Nome curto do assunto, cortado em palavra inteira (nunca no meio de uma palavra).
     */
    private function shortTitle(string $title): string
    {
        $title = trim($title);

        if (mb_strlen($title) <= 32) {
            return $title;
        }

        return rtrim(Str::beforeLast(mb_substr($title, 0, 33), ' '), ' ,;-');
    }

    /**
     * Confere o que a IA devolveu: ids válidos e sem repetição, serviços primeiro, assuntos obrigatórios e já respondidos
     * presentes, e exatamente 10 perguntas (completando com as padrão quando faltar).
     *
     * @param  array<mixed>  $items
     * @param  array<string, array{topic: string, section: string, label: string, question: string, hint: string, sample: string, sample_summary: string, reply: string}>  $current
     * @param  list<string>  $answered
     * @return array<string, array{title: string, label: string, section: string, question: string, hint: string, client_question: string}>
     */
    private function validQuestionSet(array $items, array $current, array $answered): array
    {
        $sections = $this->script->sections();
        $defaults = $this->script->defaultQuestions();
        $known = $current + $defaults;
        $set = [];

        foreach ($items as $item) {
            $id = is_array($item) ? ($item['id'] ?? null) : null;
            $question = is_array($item) ? trim((string) ($item['question'] ?? '')) : '';
            $label = is_array($item) ? trim((string) ($item['label'] ?? '')) : '';

            if (! is_string($id) || ! preg_match('/^[a-z][a-z0-9_]{2,29}$/', $id) || $id === InterviewScript::ONBOARDING || isset($set[$id]) || $question === '') {
                continue;
            }

            $section = $item['section'] ?? null;

            $set[$id] = [
                'title' => $this->shortTitle((string) ($item['title'] ?? '')),
                'label' => Str::limit($label !== '' ? $label : ($known[$id]['label'] ?? ''), 60, ''),
                'section' => is_string($section) && array_key_exists($section, $sections) ? $section : ($known[$id]['section'] ?? 'work'),
                'question' => Str::limit($question, 160),
                'hint' => Str::limit(trim((string) ($item['hint'] ?? '')), 160),
                'client_question' => Str::limit(trim((string) ($item['client_question'] ?? '')), 120),
            ];

            if ($set[$id]['label'] === '') {
                unset($set[$id]);
            }
        }

        $fromKnown = fn (string $id): array => [
            'title' => $known[$id]['topic'],
            'label' => $known[$id]['label'],
            'section' => $known[$id]['section'],
            'question' => $known[$id]['question'],
            'hint' => $known[$id]['hint'],
            'client_question' => '',
        ];

        $mustStay = array_values(array_unique([...InterviewScript::REQUIRED_TOPICS, ...$answered]));

        foreach ($mustStay as $id) {
            if (! isset($set[$id]) && isset($known[$id])) {
                $set[$id] = $fromKnown($id);
            }
        }

        foreach (array_keys($defaults) as $id) {
            if (count($set) >= InterviewScript::BUSINESS_QUESTION_COUNT) {
                break;
            }

            $set[$id] ??= $fromKnown($id);
        }

        while (count($set) > InterviewScript::BUSINESS_QUESTION_COUNT) {
            $removable = collect(array_reverse(array_keys($set)))->first(fn (string $id): bool => ! in_array($id, $mustStay, true));

            if ($removable === null) {
                break;
            }

            unset($set[$removable]);
        }

        return isset($set['services']) ? ['services' => $set['services']] + $set : $set;
    }

    /**
     * Confere se o que o prestador quer ensinar (correção ou complemento) contradiz uma regra já confirmada.
     *
     * Na correção, a regra antiga do próprio item é substituída de propósito, então só as outras contam.
     * No complemento, a regra do próprio item também é comparada. Sem IA (ou se ela falhar), não há checagem.
     *
     * @param  array<string, array{answer: string, summary: string, status: string, reply: string, origin: string}>  $answers
     * @return array{message: string, rules: list<string>, prevail: array<string, string>, exception: array<string, string>}|null
     */
    public function findConflict(string $questionId, string $mode, string $text, array $answers): ?array
    {
        if (! $this->isEnabled()) {
            return null;
        }

        $questions = $this->script->questions();
        $rules = [];

        foreach ($questions as $id => $question) {
            if (($answers[$id]['status'] ?? null) !== InterviewScript::STATUS_CONFIRMED) {
                continue;
            }

            if ($id === $questionId && $mode !== self::MODE_COMPLEMENT) {
                continue;
            }

            $rules[$id] = "- [{$id}] {$question['label']}: {$answers[$id]['summary']}";
        }

        if ($rules === []) {
            return null;
        }

        $summarySchema = [
            'type' => 'array',
            'items' => [
                'type' => 'object',
                'properties' => ['id' => ['type' => 'string'], 'summary' => ['type' => 'string']],
                'required' => ['id', 'summary'],
            ],
        ];

        try {
            $result = $this->ai->generateJson(
                'Você ajuda um pequeno prestador de serviços a ensinar o assistente de atendimento dele. '
                    .($questionId === InterviewScript::ONBOARDING
                        ? 'Ele está ensinando as regras de como o assistente deve trabalhar, como a um funcionário novo. '
                        : 'Ele quer '.($mode === self::MODE_COMPLEMENT ? 'acrescentar uma informação a' : 'corrigir').' um item do perfil. ')
                    .'Verifique se o novo texto contradiz alguma das regras já confirmadas (por exemplo: diz que faz algo que a regra diz que não faz, muda um preço, um horário ou uma condição). '
                    .'Informações que só detalham ou somam, sem contradizer, NÃO são conflito. '
                    .'Devolva "conflict": true apenas se houver contradição real. Nesse caso: '
                    .'"message": 1 ou 2 frases simples explicando a contradição ao prestador, citando a regra antiga e o que ele escreveu; '
                    .'"conflicting_ids": os ids das regras contraditas; '
                    .'"prevail": como cada item afetado fica se o NOVO texto valer (inclua sempre o item "'.$questionId.'" e cada regra contradita), com frases curtas na terceira pessoa; '
                    .'"exception": como os mesmos itens ficam se a regra antiga continuar valendo como regra geral e o novo texto virar uma exceção (lista vazia se não fizer sentido). '
                    .'Use somente os ids informados. Nunca invente informações.',
                "Regras já confirmadas:\n".implode("\n", $rules)."\n\n"
                    ."Item que está sendo alterado: [{$questionId}] {$questions[$questionId]['label']}\n"
                    .'Novo texto do prestador: "'.trim($text).'"',
                [
                    'type' => 'object',
                    'properties' => [
                        'conflict' => ['type' => 'boolean'],
                        'message' => ['type' => 'string'],
                        'conflicting_ids' => ['type' => 'array', 'items' => ['type' => 'string']],
                        'prevail' => $summarySchema,
                        'exception' => $summarySchema,
                    ],
                    'required' => ['conflict', 'message', 'conflicting_ids', 'prevail', 'exception'],
                ],
            );
        } catch (AiRequestFailed $exception) {
            report($exception);

            return null;
        }

        $conflicting = collect($result['conflicting_ids'] ?? [])
            ->filter(fn (mixed $id): bool => is_string($id) && array_key_exists($id, $rules))
            ->unique()
            ->values()
            ->all();
        $message = trim((string) ($result['message'] ?? ''));
        $prevail = $this->summariesFrom($result['prevail'] ?? [], $questions);

        if (($result['conflict'] ?? false) !== true || $conflicting === [] || $message === '' || ! isset($prevail[$questionId])) {
            return null;
        }

        $exception = $this->summariesFrom($result['exception'] ?? [], $questions);

        return [
            'message' => $message,
            'rules' => $conflicting,
            'prevail' => $prevail,
            'exception' => isset($exception[$questionId]) ? $exception : [],
        ];
    }

    /**
     * Transcreve a fala gravada. Devolve null quando não há IA ou ela não conseguiu entender o áudio.
     */
    public function transcribe(string $audio, string $mimeType, string $questionId, ?string $questionText = null): ?string
    {
        if (! $this->isEnabled()) {
            return null;
        }

        try {
            $text = $this->ai->transcribe($audio, $mimeType, $questionText ?? $this->script->questions()[$questionId]['question'] ?? '');
        } catch (AiRequestFailed $exception) {
            report($exception);

            return null;
        }

        $text = Str::limit(trim($text), 500, '');

        return $text !== '' ? $text : null;
    }

    /**
     * Guia de atendimento: como o assistente vai tratar os clientes, com base só no que foi confirmado.
     *
     * @param  array<string, array{answer: string, summary: string, status: string, reply: string, origin: string}>  $answers
     * @param  list<array{id: string, text: string, origin: string}>  $extras  regras ensinadas fora do roteiro
     * @return array{instructions: list<string>, example: string, source: string}
     */
    public function serviceGuide(array $answers, array $extras = []): array
    {
        $fallback = $this->rulesGuide($answers, $extras);

        if (! $this->isEnabled()) {
            return $fallback;
        }

        $profile = $this->business->profile();

        try {
            $result = $this->ai->generateJson(
                'Você configura o assistente de atendimento por WhatsApp de um pequeno prestador de serviços. '
                    .'A partir do que o prestador ensinou, escreva as instruções que o assistente deve seguir ao conversar com os clientes dele. '
                    .'Regras: use somente as informações confirmadas; nunca invente preço, prazo, horário, garantia ou condição; '
                    .'para cada assunto pendente, instrua a avisar o cliente que vai confirmar com o prestador; '
                    .'respeite o jeito de falar e os limites que o prestador definiu. '
                    .'Escreva de 5 a 9 instruções curtas, no imperativo e fáceis de entender por alguém sem conhecimento técnico. '
                    .'Inclua também um exemplo curto de resposta do assistente a um cliente que pergunta sobre o serviço principal, no tom definido.',
                $this->businessContext($answers)."\n\n"
                    .$this->extrasContext($extras)
                    .'Assuntos pendentes: '.$this->pendingTopics($answers)."\n"
                    ."Nome do prestador: {$profile['owner_first_name']}",
                [
                    'type' => 'object',
                    'properties' => [
                        'instructions' => ['type' => 'array', 'items' => ['type' => 'string']],
                        'example' => ['type' => 'string'],
                    ],
                    'required' => ['instructions', 'example'],
                ],
            );
        } catch (AiRequestFailed $exception) {
            report($exception);

            return $fallback;
        }

        $instructions = collect($result['instructions'] ?? [])
            ->filter(fn (mixed $instruction): bool => is_string($instruction) && trim($instruction) !== '')
            ->map(fn (string $instruction): string => trim($instruction))
            ->take(10)
            ->values()
            ->all();

        if ($instructions === []) {
            return $fallback;
        }

        return [
            'instructions' => $instructions,
            'example' => trim((string) ($result['example'] ?? '')),
            'source' => self::SOURCE_AI,
        ];
    }

    private function interviewerInstructions(): string
    {
        return 'Você é o assistente do ServiceFlow e está entrevistando um pequeno prestador de serviços '
            .'para aprender como ele trabalha e como deve atender os clientes dele pelo WhatsApp. '
            .'Analise a resposta à pergunta e devolva: '
            .'"status": "confirmed" quando a resposta traz a informação pedida, ou "pending" quando é vaga, demonstra dúvida ("não sei", "depois vejo"), foge do assunto ou não responde; '
            .'"summary": uma frase curta (até 180 caracteres, salvo indicação em contrário), na terceira pessoa, só com o que foi dito, sem acrescentar nada (vazio se pendente); '
            .'"reply": uma fala curta (1 ou 2 frases), simpática e simples, dizendo como você vai usar essa informação ao atender os clientes. '
            .'Se for pendente, diga que deixa marcado para confirmar depois e que não vai inventar a resposta. '
            .'Se o preço depender de avaliação, diga que não vai informar preço definitivo sem conhecer as condições do serviço. '
            .'Nunca invente informações.';
    }

    /**
     * Dados do negócio e o que já foi aprendido, para dar contexto à IA.
     *
     * @param  array<string, array{answer: string, summary: string, status: string, reply: string, origin: string}>  $answers
     */
    private function businessContext(array $answers): string
    {
        $profile = $this->business->profile();
        $lines = [
            "Negócio: {$profile['business_name']} ({$profile['activity']})",
            "Cidade: {$profile['city']}. Região atendida: {$profile['region']}",
        ];

        $learned = $this->confirmedItems($answers);

        if ($learned !== []) {
            $lines[] = 'Informações confirmadas até agora:';

            foreach ($learned as $label => $summary) {
                $lines[] = "- {$label}: {$summary}";
            }
        }

        return implode("\n", $lines);
    }

    /**
     * Regras extras como contexto para a IA (vazio quando não há nenhuma).
     *
     * @param  list<array{id: string, text: string, origin: string}>  $extras
     */
    private function extrasContext(array $extras): string
    {
        if ($extras === []) {
            return '';
        }

        return "Outras regras ensinadas pelo prestador:\n".implode("\n", array_map(fn (array $extra): string => "- {$extra['text']}", $extras))."\n";
    }

    /**
     * Guia montado por regras quando não há IA.
     *
     * @param  array<string, array{answer: string, summary: string, status: string, reply: string, origin: string}>  $answers
     * @param  list<array{id: string, text: string, origin: string}>  $extras
     * @return array{instructions: list<string>, example: string, source: string}
     */
    private function rulesGuide(array $answers, array $extras = []): array
    {
        $profile = $this->business->profile();
        $locale = Localization::assistantLocale();
        $instructions = [];

        foreach ($this->confirmedItems($answers) as $label => $summary) {
            $instructions[] = "{$label}: {$summary}";
        }

        foreach ($extras as $extra) {
            $instructions[] = $extra['text'];
        }

        $pending = $this->pendingTopics($answers);

        if ($pending !== 'nenhum') {
            $instructions[] = __('Quando perguntarem sobre :topics, avise que vai confirmar com :owner.', ['topics' => $pending, 'owner' => $profile['owner_first_name']], $locale);
        }

        $instructions[] = __('Nunca invente preço, horário ou condição que não foi confirmada.', [], $locale);

        return [
            'instructions' => $instructions,
            'example' => __('Olá! Aqui é o assistente da :business. Me conta o que você precisa que eu já te ajudo.', ['business' => $profile['business_name']], $locale),
            'source' => self::SOURCE_RULES,
        ];
    }

    /**
     * @param  array<string, array{answer: string, summary: string, status: string, reply: string, origin: string}>  $answers
     * @return array<string, string>
     */
    private function confirmedItems(array $answers): array
    {
        $items = [];

        foreach ($this->script->questions() as $id => $question) {
            if (($answers[$id]['status'] ?? null) === InterviewScript::STATUS_CONFIRMED) {
                $items[$question['label']] = $answers[$id]['summary'];
            }
        }

        return $items;
    }

    /**
     * Resumos por item devolvidos pela IA, só com ids conhecidos e texto preenchido.
     *
     * @param  array<string, mixed>  $questions
     * @return array<string, string>
     */
    private function summariesFrom(mixed $items, array $questions): array
    {
        $summaries = [];

        foreach (is_array($items) ? $items : [] as $item) {
            $id = is_array($item) ? ($item['id'] ?? null) : null;
            $summary = is_array($item) ? trim((string) ($item['summary'] ?? '')) : '';

            if (is_string($id) && array_key_exists($id, $questions) && $summary !== '') {
                $summaries[$id] = Str::limit($summary, $this->script->summaryLimit($id));
            }
        }

        return $summaries;
    }

    /**
     * @param  array<string, array{answer: string, summary: string, status: string, reply: string, origin: string}>  $answers
     */
    private function pendingTopics(array $answers): string
    {
        $topics = [];

        foreach ($this->script->plannedQuestions($answers) as $id) {
            if (($answers[$id]['status'] ?? null) !== InterviewScript::STATUS_CONFIRMED) {
                $topics[] = mb_strtolower($this->script->questions()[$id]['label']);
            }
        }

        return $topics !== [] ? implode(', ', $topics) : 'nenhum';
    }
}
