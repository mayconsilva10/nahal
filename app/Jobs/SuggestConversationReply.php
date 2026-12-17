<?php

namespace App\Jobs;

use App\Models\Message;
use App\Support\Ai\ConversationAssistant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Pede ao assistente uma sugestão de resposta para a mensagem recebida (Modo Assistente, §9).
 *
 * Despachado com um pequeno atraso para juntar mensagens enviadas em sequência: só a última é analisada.
 */
class SuggestConversationReply implements ShouldQueue
{
    use Queueable;

    /**
     * Segundos de espera antes de analisar, para o cliente terminar de escrever.
     */
    public const DELAY_SECONDS = 5;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [15, 60];

    public bool $deleteWhenMissingModels = true;

    public function __construct(public Message $message) {}

    public function handle(ConversationAssistant $assistant): void
    {
        $assistant->analyze($this->message);
    }
}
