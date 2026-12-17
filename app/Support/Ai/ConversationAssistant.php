<?php

namespace App\Support\Ai;

use App\Enums\MessageDirection;
use App\Enums\TriageStatus;
use App\Models\Conversation;
use App\Models\Message;
use App\Support\Agenda\AppointmentBooker;
use App\Support\Clients\ClientDetailsRecorder;
use App\Support\Localization;
use App\Support\Quotes\QuoteAnswerRecorder;
use App\Support\Triage\TriageRecorder;
use App\Support\WhatsApp\MessageSender;
use App\Support\WhatsApp\ServiceWindowClosed;
use Illuminate\Support\Str;

/**
 * Assistente das conversas reais do WhatsApp (§9). Lê a conversa e escreve a próxima resposta, ou avisa que a
 * conversa precisa do prestador (desconto, reclamação, agendamento, preço não cadastrado, dúvida).
 *
 * Modo Assistente (padrão): a resposta fica como sugestão, que o prestador revisa antes de enviar.
 * Resposta automática (Modo Copiloto, `organizations.auto_reply`): a resposta sai na hora pelo WhatsApp;
 * o que precisa do prestador continua com ele, mas o cliente recebe uma resposta de espera para não ficar sem retorno.
 *
 * Responde só com o que a organização ensinou (cadastro, entrevista e catálogo), sem inventar.
 *
 * Com orçamento enviado esperando resposta, também lê se o cliente aprovou ou recusou: resposta clara muda a
 * situação do orçamento (o prestador é avisado e pode desfazer); resposta confusa vai para o prestador.
 *
 * Na mesma leitura, anota o que o cliente contou sobre ele (nome, e-mail, endereço, interesse): campos vazios são
 * preenchidos; o resto vira sugestão para o prestador decidir (ClientDetailsRecorder).
 *
 * Com a permissão "Marcar horários na sua agenda", marca, remarca e desmarca horários sozinho, só nos horários livres
 * (AppointmentBooker). O prestador é avisado e pode desfazer; horário pedido que não está livre vira oferta de outros horários.
 */
class ConversationAssistant
{
    public const ACTION_REPLY = 'reply';

    public const ACTION_HUMAN = 'human';

    /**
     * Quantidade de mensagens recentes enviadas como contexto.
     */
    private const HISTORY_LIMIT = 20;

    private const REASON_LIMIT = 200;

    /**
     * Quantas mídias seguidas do cliente (ainda sem resposta) são lidas por análise.
     */
    private const MEDIA_LIMIT = 3;

    /**
     * Depois de uma resposta escrita pelo prestador, a resposta automática fica pausada por este tempo:
     * ele está na conversa, então o assistente só sugere.
     */
    public const PROVIDER_ACTIVE_MINUTES = 30;

    /**
     * A pausa acaba antes se o cliente escreveu depois do prestador e ficou este tempo sem resposta:
     * o prestador saiu da conversa e o assistente volta a responder.
     */
    public const CLIENT_UNANSWERED_MINUTES = 5;

    public const UNREADABLE_REASON = 'O cliente enviou uma figurinha ou arquivo que o assistente não conseguiu ler.';

    /**
     * Fotos e vídeos não vão para a IA (consumiriam muitos tokens): o cliente recebe este pedido, sem chamar a IA.
     */
    public const VIDEO_REPLY = 'Recebi seu vídeo, mas por aqui não consigo assistir vídeos. Pode me mandar por texto, PDF ou áudio, por favor?';

    public const PHOTO_REPLY = 'Recebi sua foto, mas por aqui não consigo ver imagens. Pode me mandar por texto, PDF ou áudio, por favor?';

    public const DOCUMENT_TOO_LARGE_REPLY = 'Recebi seu PDF, mas ele é grande demais para eu ler por aqui. Pode me mandar um PDF menor (até 5 MB e 20 páginas), um resumo por texto ou um áudio, por favor?';

    private const DOCUMENT_TOO_LARGE_REASON = 'O cliente enviou um PDF grande demais para o assistente ler. A resposta pede um arquivo menor, texto ou áudio.';

    /**
     * Resposta e motivo (mostrado ao prestador) para cada tipo de mídia que o assistente não abre.
     *
     * @var array<string, array{reply: string, reason: string}>
     */
    /**
     * Regras da ficha de triagem, acrescentadas às instruções quando o prestador tem roteiros ligados.
     * A IA coleta e classifica; nunca aceita nem recusa o cliente, nem dá opinião técnica ou jurídica.
     */
    private const TRIAGE_INSTRUCTIONS = 'Ficha de triagem: se o pedido do cliente se encaixar em um dos roteiros de "Fichas de triagem", preencha "triage": '
        .'em "script", o nome exato do roteiro (ou texto vazio se nenhum se encaixar); em "answers", tudo o que o cliente já informou na conversa, '
        .'com "field" = a chave entre colchetes do campo e "value" = a resposta (datas no formato dd/mm/aaaa; não preencha campos de foto). '
        .'Enquanto faltar item obrigatório, a sua resposta pergunta o próximo item que falta, um por vez, em linguagem simples; '
        .'se um valor estiver marcado como inválido, peça com educação para o cliente conferir. '
        .'Antes de pedir um documento de identidade pela primeira vez, diga em poucas palavras que o dado é usado só para analisar o pedido. '
        .'Para campos de foto, peça a foto ao cliente quando chegar a vez dela; ela fica guardada para o prestador. '
        .'Em "status": "coletando" enquanto faltar item obrigatório; "pronto" quando todos os obrigatórios foram respondidos e nada se encaixa em "Não atende quando"; '
        .'"fora" quando uma resposta do cliente se encaixa em "Não atende quando". '
        .'Nunca diga ao cliente se ele tem direito, se o pedido será aceito ou recusado, nem dê opinião técnica ou jurídica sobre o caso: '
        .'quando a ficha estiver completa ("pronto" ou "fora"), agradeça e diga que o responsável vai analisar e retorna. '
        .'Em "summary", escreva para o prestador, em 1 ou 2 frases, a situação do cliente e por que a ficha está nesse status.';

    private const UNOPENED_MEDIA = [
        'video' => ['reply' => self::VIDEO_REPLY, 'reason' => 'O cliente enviou um vídeo, que o assistente não assiste. A resposta pede texto, PDF ou áudio.'],
        'image' => ['reply' => self::PHOTO_REPLY, 'reason' => 'O cliente enviou uma foto, que o assistente não vê. A resposta pede texto, PDF ou áudio.'],
    ];

    /**
     * Como cada mídia lida aparece no histórico enviado à IA.
     */
    private const MEDIA_LABELS = [
        'audio' => 'áudio transcrito',
        'voice' => 'áudio transcrito',
        'document' => 'documento; resumo automático',
    ];

    public function __construct(
        private AiProvider $ai,
        private BusinessKnowledge $knowledge,
        private MessageSender $sender,
        private MediaReader $media,
        private TriageRecorder $triage,
        private QuoteAnswerRecorder $quoteAnswers,
        private ClientDetailsRecorder $clientDetails,
        private AiContext $context,
    ) {}

    public function isEnabled(): bool
    {
        return $this->ai->isConfigured();
    }

    /**
     * Analisa a conversa a partir da mensagem recebida e envia a resposta (resposta automática ligada),
     * grava a sugestão ou pede atendimento humano.
     *
     * Não faz nada quando o plano está pausado, quando a mensagem já não é a última do cliente, quando o prestador já respondeu
     * ou quando a janela de 24 horas fechou.
     *
     * @throws AiRequestFailed
     */
    public function analyze(Message $message): void
    {
        // Roda na fila, sem usuário logado: a organização da conversa define o idioma e a quem o uso é anotado.
        $this->context->for($message->conversation->organization, fn () => $this->analyzeForOrganization($message));
    }

    /**
     * @throws AiRequestFailed
     */
    private function analyzeForOrganization(Message $message): void
    {
        $conversation = $message->conversation;

        // Plano pausado (teste acabou ou pagamento recusado): nada de resposta nem sugestão; a mensagem já está guardada.
        if ($conversation->organization->isAssistantPaused()) {
            return;
        }

        if (! $this->isEnabled() || ! $this->isAwaitingReply($conversation, $message)) {
            return;
        }

        // Foto esperada pela ficha de triagem fica guardada para o prestador; a IA segue com a próxima pergunta.
        $photoKept = $message->type === 'image' && $this->triage->keepPhoto($conversation);

        if (isset(self::UNOPENED_MEDIA[$message->type]) && ! $photoKept) {
            $unopened = self::UNOPENED_MEDIA[$message->type];
            $this->replyOrSuggest($conversation, $message, $this->toClient($unopened['reply']), $unopened['reason']);

            return;
        }

        $this->readPendingMedia($conversation, $message);

        if ($this->media->wasTooLarge($message)) {
            $this->replyOrSuggest($conversation, $message, $this->toClient(self::DOCUMENT_TOO_LARGE_REPLY), self::DOCUMENT_TOO_LARGE_REASON);

            return;
        }

        if (! $photoKept && blank($message->body) && blank($message->media_text)) {
            $this->askForHuman($conversation, $message, self::UNREADABLE_REASON);

            return;
        }

        $scripts = $this->triage->activeScripts($conversation);
        $pendingQuote = $this->quoteAnswers->pendingQuote($conversation);
        $booker = AppointmentBooker::isAllowed($conversation->organization) ? AppointmentBooker::forOrganization($conversation->organization) : null;
        $result = $this->draftReply(
            $this->knowledge->forOrganization($conversation->organization),
            $this->history($conversation),
            withTriage: $scripts->isNotEmpty(),
            pendingQuote: $pendingQuote === null ? null : $this->quoteAnswers->describe($pendingQuote),
            clientRecord: $this->clientDetails->describe($conversation->contact),
            agenda: $booker?->describe($conversation->contact),
        );

        if ($result['client_details'] !== null) {
            $this->clientDetails->record($conversation->contact, $result['client_details']);
        }

        // O que o cliente respondeu vale mesmo que a conversa tenha mudado enquanto a IA pensava.
        if ($result['triage'] !== null) {
            $this->triage->record($conversation, $result['triage'], $scripts);
        }

        $quoteDecision = $pendingQuote !== null && $result['quote_answer'] !== null
            ? $this->quoteAnswers->record($pendingQuote, $message, $result['quote_answer'])
            : QuoteAnswerRecorder::NONE;

        // O horário vale mesmo que a conversa tenha mudado enquanto a IA pensava: o cliente já escolheu.
        $booking = $booker !== null && $result['appointment'] !== null
            ? $booker->record($conversation, $message, $result['appointment'])
            : null;

        $reply = $result['reply'];
        $reason = $result['reason'];

        if ($quoteDecision === QuoteAnswerRecorder::UNCLEAR) {
            $result['action'] = self::ACTION_HUMAN;
            $reason = QuoteAnswerRecorder::noteFor($pendingQuote, $quoteDecision);
        } elseif ($quoteDecision !== QuoteAnswerRecorder::NONE) {
            $reason = Str::limit(trim(QuoteAnswerRecorder::noteFor($pendingQuote, $quoteDecision).' '.$reason), 250);
        }

        if ($booking !== null && $booking['status'] === AppointmentBooker::UNAVAILABLE) {
            // Horário pedido não está livre: a confirmação da IA não vale; o cliente recebe outros horários.
            $reply = (string) $booking['reply'];
            $reason = $booking['note'];
            $result['action'] = $booking['needs_provider'] ? self::ACTION_HUMAN : self::ACTION_REPLY;
        } elseif ($booking !== null && $booking['note'] !== '') {
            $reason = Str::limit(trim($booking['note'].' '.$reason), 250);
        }

        // A conversa pode ter mudado enquanto a IA pensava (nova mensagem ou resposta do prestador).
        if (! $this->isAwaitingReply($conversation->refresh(), $message)) {
            return;
        }

        if ($result['action'] === self::ACTION_REPLY && $reply !== '') {
            $this->replyOrSuggest($conversation, $message, $reply, $reason !== '' ? $reason : 'Resposta montada com as informações do seu negócio.');

            return;
        }

        $reason = $reason !== '' ? $reason : 'O assistente não tem certeza da resposta.';

        // Com a resposta automática, o cliente não fica sem resposta: recebe um aviso de que o prestador vai confirmar.
        if ($reply !== '' && $this->canReplyByItself($conversation, $message)) {
            $this->sendReply($conversation, $reply);
        }

        $this->askForHuman($conversation, $message, $reason);
    }

    /**
     * Pede à IA a próxima resposta para a conversa, com base no conhecimento do negócio.
     * Também usado pelo teste do assistente, que simula uma conversa sem enviar nada pelo WhatsApp.
     *
     * Com $withTriage, também preenche a ficha de triagem com o que o cliente já respondeu.
     * Com $pendingQuote (orçamento enviado esperando resposta), também diz se o cliente aprovou ou recusou.
     * Com $clientRecord (cadastro atual do cliente), também diz o que o cliente contou sobre ele.
     * Com $agenda (horários livres e compromissos do cliente), também diz se é para marcar, remarcar ou desmarcar.
     *
     * @return array{action: string, reply: string, reason: string, triage: array<string, mixed>|null, quote_answer: array<string, mixed>|null, client_details: array<string, mixed>|null, appointment: array<string, mixed>|null}
     *
     * @throws AiRequestFailed
     */
    public function draftReply(string $knowledge, string $history, bool $withTriage = false, ?string $pendingQuote = null, ?string $clientRecord = null, ?string $agenda = null): array
    {
        $schema = [
            'type' => 'object',
            'properties' => [
                'action' => ['type' => 'string', 'enum' => [self::ACTION_REPLY, self::ACTION_HUMAN]],
                'reply' => ['type' => 'string'],
                'reason' => ['type' => 'string'],
            ],
            'required' => ['action', 'reply', 'reason'],
        ];

        if ($withTriage) {
            $schema['properties']['triage'] = [
                'type' => 'object',
                'properties' => [
                    'script' => ['type' => 'string'],
                    'answers' => [
                        'type' => 'array',
                        'items' => [
                            'type' => 'object',
                            'properties' => ['field' => ['type' => 'string'], 'value' => ['type' => 'string']],
                            'required' => ['field', 'value'],
                        ],
                    ],
                    'status' => ['type' => 'string', 'enum' => array_column(TriageStatus::cases(), 'value')],
                    'summary' => ['type' => 'string'],
                ],
                'required' => ['script', 'answers', 'status', 'summary'],
            ];
            $schema['required'][] = 'triage';
        }

        if ($pendingQuote !== null) {
            $schema['properties']['quote_answer'] = $this->quoteAnswers->schema();
            $schema['required'][] = 'quote_answer';
        }

        if ($clientRecord !== null) {
            $schema['properties']['client_details'] = $this->clientDetails->schema();
            $schema['required'][] = 'client_details';
        }

        if ($agenda !== null) {
            $schema['properties']['appointment'] = AppointmentBooker::schema();
            $schema['required'][] = 'appointment';
        }

        $result = $this->ai->generateJson(
            $this->instructions(canSchedule: $agenda !== null)
                .($withTriage ? ' '.self::TRIAGE_INSTRUCTIONS : '')
                .($pendingQuote !== null ? ' '.QuoteAnswerRecorder::INSTRUCTIONS : '')
                .($pendingQuote !== null && $agenda !== null ? ' '.QuoteAnswerRecorder::SCHEDULE_AFTER_APPROVAL : '')
                .($clientRecord !== null ? ' '.ClientDetailsRecorder::INSTRUCTIONS : '')
                .($agenda !== null ? ' '.AppointmentBooker::INSTRUCTIONS : ''),
            $knowledge."\n\n".($pendingQuote !== null ? $pendingQuote."\n\n" : '').($clientRecord !== null ? $clientRecord."\n\n" : '').($agenda !== null ? $agenda."\n\n" : '').$history,
            $schema,
        );

        return [
            'action' => ($result['action'] ?? null) === self::ACTION_REPLY ? self::ACTION_REPLY : self::ACTION_HUMAN,
            'reply' => trim((string) ($result['reply'] ?? '')),
            'reason' => Str::limit(trim((string) ($result['reason'] ?? '')), self::REASON_LIMIT),
            'triage' => $withTriage && is_array($result['triage'] ?? null) ? $result['triage'] : null,
            'quote_answer' => $pendingQuote !== null && is_array($result['quote_answer'] ?? null) ? $result['quote_answer'] : null,
            'client_details' => $clientRecord !== null && is_array($result['client_details'] ?? null) ? $result['client_details'] : null,
            'appointment' => $agenda !== null && is_array($result['appointment'] ?? null) ? $result['appointment'] : null,
        ];
    }

    /**
     * A mensagem veio do cliente, nada chegou ou foi enviado depois dela e ainda dá para responder com texto livre.
     *
     * Usa a ordem de gravação (id), não o horário do WhatsApp: a Meta pode entregar uma mensagem com atraso,
     * depois de uma resposta do prestador que ainda não a tinha visto.
     */
    private function isAwaitingReply(Conversation $conversation, Message $message): bool
    {
        return $message->direction === MessageDirection::Inbound
            && ! $conversation->messages()->where('id', '>', $message->id)->exists()
            && $conversation->isServiceWindowOpen();
    }

    /**
     * O prestador escreveu na conversa há pouco (sem ser pelo assistente nem pelo sistema, como o envio do orçamento) e não deixou o cliente sem resposta:
     * uma mensagem anterior do cliente, enviada depois da dele, que esperou CLIENT_UNANSWERED_MINUTES
     * sem resposta mostra que ele saiu da conversa.
     */
    private function providerIsActive(Conversation $conversation, Message $message): bool
    {
        $lastProviderMessage = $conversation->messages()
            ->where('direction', MessageDirection::Outbound)
            ->where('sent_by_assistant', false)
            ->where('sent_by_system', false)
            ->where('sent_at', '>=', now()->subMinutes(self::PROVIDER_ACTIVE_MINUTES))
            ->latest('id')
            ->first();

        if ($lastProviderMessage === null) {
            return false;
        }

        $receivedAt = $message->sent_at ?? now();

        return ! $conversation->messages()
            ->where('direction', MessageDirection::Inbound)
            ->whereBetween('id', [$lastProviderMessage->id + 1, $message->id - 1])
            ->where('sent_at', '<=', $receivedAt->copy()->subMinutes(self::CLIENT_UNANSWERED_MINUTES))
            ->exists();
    }

    /**
     * Com a resposta automática ligada (e o prestador fora da conversa), envia; senão, grava como sugestão.
     */
    private function replyOrSuggest(Conversation $conversation, Message $message, string $reply, string $reason): void
    {
        if ($this->canReplyByItself($conversation, $message)) {
            $this->sendReply($conversation, $reply);

            return;
        }

        $conversation->update([
            'suggestion_body' => $reply,
            'suggestion_reason' => $reason,
            'suggestion_message_id' => $message->id,
            'needs_human' => false,
            'human_reason' => null,
        ]);
    }

    /**
     * A resposta automática está ligada e o prestador não está na conversa.
     */
    private function canReplyByItself(Conversation $conversation, Message $message): bool
    {
        return $conversation->organization->auto_reply && ! $this->providerIsActive($conversation, $message);
    }

    /**
     * Envia a resposta pelo WhatsApp. Se o envio falhar, a mensagem fica com "Tentar de novo" na conversa.
     */
    private function sendReply(Conversation $conversation, string $reply): void
    {
        try {
            $this->sender->sendText($conversation, $reply, sentByAssistant: true);
        } catch (ServiceWindowClosed) {
            return;
        }

        $conversation->clearAssistant();
    }

    /**
     * Lê as mídias que o cliente mandou desde a última mensagem do prestador (áudios em sequência, foto + texto...).
     */
    private function readPendingMedia(Conversation $conversation, Message $message): void
    {
        $lastOutboundId = $conversation->messages()->where('direction', MessageDirection::Outbound)->max('id') ?? 0;

        $conversation->messages()
            ->where('direction', MessageDirection::Inbound)
            ->whereBetween('id', [$lastOutboundId + 1, $message->id])
            ->whereIn('type', MediaReader::READABLE_TYPES)
            ->whereNull('media_text')
            ->latest('id')
            ->limit(self::MEDIA_LIMIT)
            ->get()
            ->each(fn (Message $pending) => $this->media->read($pending));

        $message->refresh();
    }

    /**
     * Resposta fixa ao cliente no idioma do assistente da organização.
     */
    private function toClient(string $reply): string
    {
        return __($reply, [], Localization::assistantLocale());
    }

    private function askForHuman(Conversation $conversation, Message $message, string $reason): void
    {
        $conversation->update([
            'suggestion_body' => null,
            'suggestion_reason' => null,
            'suggestion_message_id' => $message->id,
            'needs_human' => true,
            'human_reason' => $reason,
        ]);
    }

    /**
     * Com $canSchedule, marcar horário deixa de ser motivo para chamar o prestador (o assistente marca nos horários livres).
     */
    private function instructions(bool $canSchedule = false): string
    {
        return 'Você é o assistente de atendimento por WhatsApp de um pequeno prestador de serviços. '
            .'Leia a conversa e escreva a próxima resposta para o cliente; ela pode ser enviada sem revisão do prestador. '
            .'Regras: use somente as informações do negócio fornecidas; nunca invente preço, serviço, prazo, horário, garantia, endereço, disponibilidade ou compromisso. '
            .'Preço "sob avaliação" não tem valor: explique que é preciso avaliar antes. '
            .'Se faltar informação para responder, pergunte ao cliente o que falta (ex.: modelo do aparelho, endereço, melhor horário) ou diga que vai confirmar com o prestador. '
            .'Áudios, fotos e documentos do cliente aparecem como transcrição, descrição ou resumo automáticos: use esse conteúdo, '
            .'mas não dê diagnóstico, orçamento ou prazo só pelo que aparece numa foto. '
            .'Na conversa, "Prestador" é o dono do negócio escrevendo pessoalmente e "Assistente" são respostas suas enviadas antes. '
            .'O que o prestador escreveu na conversa é a verdade e vale mais que as informações cadastradas: nunca contradiga o prestador '
            .'e nunca diga que ele confirmou, negou ou decidiu algo que ele não escreveu. '
            .'Responda só às mensagens do cliente que ainda não foram respondidas; não repita nem reabra um assunto que o prestador ou você já responderam. '
            .'Quando o cliente encerrar a conversa (agradecer, se despedir ou dizer que não precisa de mais nada), mesmo que o prestador tenha escrito por último, '
            .'devolva "action": "reply" com um agradecimento curto e simpático que combine com o que foi conversado (ex.: o serviço combinado ou a data marcada), '
            .'se colocando à disposição; não faça perguntas, não ofereça outros serviços e não peça atendimento humano por isso. '
            .'Essa despedida vale só quando a última mensagem do cliente é a própria despedida. Se, depois de um encerramento, o cliente mandar uma saudação '
            .'(ex.: "oi", "bom dia", "boa tarde") ou um assunto novo, é um novo atendimento: cumprimente de volta e pergunte como pode ajudar, '
            .'ou responda ao assunto novo; não se despeça de novo nem trate a saudação como parte da despedida anterior. '
            .'Se o cliente perguntar por um produto ou serviço claramente de outro ramo, que nada tem a ver com a atividade do negócio (ex.: lanche num negócio de ar-condicionado), '
            .'devolva "action": "reply" dizendo com educação que o negócio não trabalha com isso, conte em uma frase o que ele oferece e pergunte se pode ajudar em algo nessa área; '
            .'não peça atendimento humano por isso. Se for um serviço parecido com os do negócio que só não está cadastrado, não responda: peça atendimento humano. '
            .'Siga o guia de atendimento e o tom definidos pelo prestador. Escreva como numa conversa de WhatsApp: curto (1 a 3 frases), simpático, sem markdown. '
            .'Devolva "action": "reply" com a resposta em "reply" e, em "reason", uma frase curta para o prestador dizendo em que você se baseou. '
            .'Devolva "action": "human" (com o motivo em "reason") quando o cliente pedir desconto ou negociar preço, reclamar ou estiver insatisfeito, '
            .'pedir um serviço ou preço que não está cadastrado, '
            .($canSchedule ? '' : 'pedir para marcar um horário que precisa ser confirmado, ')
            .'falar de assunto pessoal ou delicado, mandar algo que parece enviado por engano ou que você não entende, ou quando você não tiver certeza da resposta. '
            .'Mesmo com "action": "human", escreva em "reply" uma resposta de espera para o cliente não ficar sem retorno: '
            .'diga com simpatia que vai confirmar com o responsável e retorna em breve e, quando ajudar, pergunte o que ele vai precisar saber '
            .'(ex.: no agendamento, o melhor dia, horário e endereço; numa reclamação, o que aconteceu). '
            .'A resposta de espera não decide nada: '.($canSchedule ? '' : 'não marque horário, ').'não aceite nem recuse desconto e não prometa prazo de retorno. '
            .'Se você já mandou uma resposta de espera e o prestador ainda não respondeu, não repita o mesmo texto: '
            .'responda ao que o cliente acrescentou ou diga que o responsável já foi avisado.';
    }

    private function history(Conversation $conversation): string
    {
        $contact = $conversation->contact;
        $messages = $conversation->messages()
            ->latest('sent_at')->latest('id')
            ->limit(self::HISTORY_LIMIT)
            ->get()
            ->reverse();

        $lines = ['## Conversa com '.$contact->displayName().' (mais antigas primeiro)'];

        foreach ($messages as $message) {
            $author = match (true) {
                $message->direction === MessageDirection::Inbound => 'Cliente',
                $message->sent_by_assistant => 'Assistente',
                default => 'Prestador',
            };
            $lines[] = "{$author} ({$message->sent_at->format('d/m H:i')}): {$this->historyBody($message)}";
        }

        $triage = $this->triage->describe($conversation);

        if ($triage !== null) {
            $lines[] = '';
            $lines[] = $triage;
        }

        $lines[] = '';
        $lines[] = 'Hoje é '.Localization::now()->translatedFormat('l, d/m/Y H:i').'. Escreva a próxima resposta para o cliente.';

        return implode("\n", $lines);
    }

    /**
     * Texto da mensagem no histórico: o que o cliente escreveu e, se houver, o que o assistente leu na mídia.
     */
    private function historyBody(Message $message): string
    {
        if (blank($message->media_text)) {
            if ($message->type === 'image') {
                return '[foto guardada para o prestador; você não vê o conteúdo]'.(filled($message->body) ? " Legenda: {$message->body}" : '');
            }

            return filled($message->body) ? $message->body : "[{$message->type} sem texto]";
        }

        $label = self::MEDIA_LABELS[$message->type] ?? $message->type;
        $caption = filled($message->body) ? " Legenda: {$message->body}" : '';

        return "[{$label}] {$message->media_text}{$caption}";
    }
}
