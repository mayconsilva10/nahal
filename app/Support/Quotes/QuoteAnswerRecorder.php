<?php

namespace App\Support\Quotes;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\Quote;
use App\Support\Demo\QuoteRepository;
use App\Support\Formatter;
use Illuminate\Support\Str;

/**
 * Resposta do cliente a um orçamento enviado, lida pelo assistente nas conversas reais.
 *
 * Resposta clara: o orçamento vira "Aprovado" ou "Recusado" na hora, marcado como decisão do assistente
 * (com a frase do cliente), e fica no "Precisa da sua atenção" até o prestador conferir ou desfazer.
 * Resposta que fala do orçamento mas não deixa clara a decisão: a conversa vai para o prestador.
 */
class QuoteAnswerRecorder
{
    public const APPROVED = 'approved';

    public const REFUSED = 'refused';

    public const UNCLEAR = 'unclear';

    public const NONE = 'none';

    public const DECISIONS = [self::APPROVED, self::REFUSED, self::UNCLEAR, self::NONE];

    private const EVIDENCE_LIMIT = 300;

    /**
     * Instruções acrescentadas ao assistente quando há orçamento esperando resposta.
     */
    public const INSTRUCTIONS = 'Orçamento aguardando resposta: há um orçamento enviado ao cliente (veja "Orçamento aguardando resposta"). '
        .'Preencha "quote_answer" olhando só as mensagens do cliente enviadas depois do orçamento: '
        .'"decision" = "approved" quando o cliente aceitou claramente (ex.: "pode fazer", "fechado", "pode sim", "aprovado", "vamos fazer"); '
        .'"refused" quando recusou claramente (ex.: "não vou fazer", "achei caro, deixa pra lá", "fechei com outro"); '
        .'"unclear" quando falou do orçamento mas não decidiu, pediu desconto, quer mudar itens, aceitou só uma parte ou ficou em dúvida (ex.: "vou ver", "depois te falo", "faz por menos?"); '
        .'"none" quando as mensagens não têm a ver com o orçamento. Na dúvida entre aprovar ou recusar, use "unclear". '
        .'Em "client_words", copie a frase do cliente que mostra a decisão; em "refusal_reason", o motivo da recusa se ele disse (senão, texto vazio). '
        .'Se aprovou, agradeça e diga que o responsável vai entrar em contato para combinar a data; não marque data nem horário. '
        .'Se recusou, agradeça com educação, sem insistir e sem oferecer desconto.';

    /**
     * Acrescentado quando o assistente pode marcar horários: com o orçamento aprovado, ele já combina a data.
     */
    public const SCHEDULE_AFTER_APPROVAL = 'Como você pode marcar horários na agenda, quando o cliente aprovar o orçamento '
        .'não diga que o responsável vai entrar em contato: agradeça e pergunte qual dia e horário ficam melhores, oferecendo horários livres da agenda.';

    /**
     * Orçamento enviado ao cliente da conversa que ainda espera resposta (o mais recente).
     */
    public function pendingQuote(Conversation $conversation): ?Quote
    {
        return Quote::query()
            ->where('organization_id', $conversation->organization_id)
            ->where('contact_id', $conversation->contact_id)
            ->whereIn('status', QuoteRepository::WAITING_STATUSES)
            ->where(fn ($query) => $query->whereNull('valid_until')->orWhere('valid_until', '>=', now()))
            ->latest('sent_at')
            ->latest('id')
            ->first();
    }

    /**
     * Orçamento como aparece no contexto da IA.
     */
    public function describe(Quote $quote): string
    {
        $summary = QuoteRepository::calculate($quote->items, $quote->discount_type, (float) $quote->discount_value);
        $lines = ['## Orçamento aguardando resposta', "Orçamento #{$quote->id}, enviado em ".$quote->sent_at?->format('d/m H:i').':'];

        foreach ($quote->items as $item) {
            $lines[] = '- '.$item['quantity'].'x '.$item['name'].' — '.Formatter::money($item['quantity'] * $item['unit_price']);
        }

        $lines[] = 'Total: '.Formatter::money($summary['total']);

        return implode("\n", $lines);
    }

    /**
     * Esquema da resposta da IA.
     *
     * @return array<string, mixed>
     */
    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'decision' => ['type' => 'string', 'enum' => self::DECISIONS],
                'client_words' => ['type' => 'string'],
                'refusal_reason' => ['type' => 'string'],
            ],
            'required' => ['decision', 'client_words', 'refusal_reason'],
        ];
    }

    /**
     * Aplica a decisão lida pela IA. Devolve a decisão aplicada (approved, refused, unclear) ou none.
     *
     * Só vale para respostas enviadas depois do orçamento e enquanto ele ainda espera resposta.
     *
     * @param  array<string, mixed>  $answer
     */
    public function record(Quote $quote, Message $message, array $answer): string
    {
        $decision = in_array($answer['decision'] ?? null, self::DECISIONS, true) ? $answer['decision'] : self::NONE;
        $quote->refresh();

        if ($decision === self::NONE
            || ! in_array($quote->status, QuoteRepository::WAITING_STATUSES, true)
            || ($quote->sent_at !== null && $message->sent_at !== null && $message->sent_at->lt($quote->sent_at))) {
            return self::NONE;
        }

        if ($decision === self::UNCLEAR) {
            return self::UNCLEAR;
        }

        $words = Str::limit(trim((string) ($answer['client_words'] ?? '')), self::EVIDENCE_LIMIT);
        $reason = Str::limit(trim((string) ($answer['refusal_reason'] ?? '')), 250, '');

        $quote->update([
            'status' => $decision === self::APPROVED ? 'Aprovado' : 'Recusado',
            'answered_at' => now(),
            'answered_by_assistant' => true,
            'assistant_evidence' => $words !== '' ? $words : Str::limit((string) $message->body, self::EVIDENCE_LIMIT),
            'answer_reviewed_at' => null,
            'refusal_reason' => $decision === self::REFUSED && $reason !== '' ? $reason : null,
        ]);

        return $decision;
    }

    /**
     * Motivo mostrado ao prestador na conversa.
     */
    public static function noteFor(Quote $quote, string $decision): string
    {
        return match ($decision) {
            self::APPROVED => "Orçamento #{$quote->id} marcado como aprovado pelo assistente. Confira em Orçamentos.",
            self::REFUSED => "Orçamento #{$quote->id} marcado como recusado pelo assistente. Confira em Orçamentos.",
            default => "O cliente respondeu sobre o orçamento #{$quote->id}, mas não ficou claro se aprovou. Confira e marque no orçamento.",
        };
    }
}
