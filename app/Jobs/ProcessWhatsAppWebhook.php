<?php

namespace App\Jobs;

use App\Models\WebhookFailure;
use App\Support\WhatsApp\WebhookProcessor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Processa um evento do webhook do WhatsApp fora da requisição. Repetições são seguras (deduplicação por wamid).
 */
class ProcessWhatsAppWebhook implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /**
     * @var list<int>
     */
    public array $backoff = [10, 30, 60, 120];

    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(public array $payload) {}

    public function handle(WebhookProcessor $processor): void
    {
        $processor->process($this->payload);
    }

    /**
     * Depois de todas as tentativas, grava a falha para aparecer nos logs do admin.
     */
    public function failed(?Throwable $exception): void
    {
        WebhookFailure::record(
            WebhookFailure::WHATSAPP,
            (string) json_encode($this->payload),
            $exception?->getMessage() ?: 'Falha ao processar o aviso do WhatsApp.',
        );
    }
}
