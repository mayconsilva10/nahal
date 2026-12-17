<?php

namespace App\Console\Commands;

use App\Enums\MessageStatus;
use App\Models\Conversation;
use App\Support\WhatsApp\MessageSender;
use App\Support\WhatsApp\ServiceWindowClosed;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

/**
 * Responde uma conversa existente pelo terminal (para testar o envio antes da tela de Mensagens usar dados reais).
 */
class WhatsAppSendMessage extends Command
{
    /**
     * @var string
     */
    protected $signature = 'whatsapp:send
        {to : Número do contato com DDI, como chegou no webhook (ex.: 5511999999999)}
        {message? : Texto da mensagem (dentro da janela de 24 h)}
        {--template= : Nome de um template aprovado (config serviceflow.whatsapp_templates), enviado no lugar do texto}
        {--param=* : Valores dos parâmetros do template, na ordem}';

    /**
     * @var string
     */
    protected $description = 'Envia uma mensagem de texto (dentro da janela de 24 h) ou um template aprovado numa conversa do WhatsApp';

    public function handle(MessageSender $sender): int
    {
        $waId = preg_replace('/\D/', '', (string) $this->argument('to'));

        $conversation = Conversation::query()
            ->whereHas('contact', fn (Builder $query): Builder => $query->where('wa_id', $waId))
            ->latest('last_message_at')
            ->first();

        if ($conversation === null) {
            $this->error("Nenhuma conversa com {$waId}. O contato precisa mandar uma mensagem primeiro.");

            return self::FAILURE;
        }

        $template = $this->option('template');

        if (! filled($template) && ! filled($this->argument('message'))) {
            $this->error('Informe o texto da mensagem ou um template (--template=).');

            return self::FAILURE;
        }

        try {
            $message = filled($template)
                ? $sender->sendTemplate($conversation, (string) $template, array_map('strval', (array) $this->option('param')))
                : $sender->sendText($conversation, (string) $this->argument('message'));
        } catch (ServiceWindowClosed|InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        if ($message->status === MessageStatus::Failed) {
            $this->error('Falha no envio: '.($message->error['message'] ?? 'erro desconhecido'));

            return self::FAILURE;
        }

        $this->info("Mensagem enviada ({$message->wa_message_id}).");

        return self::SUCCESS;
    }
}
