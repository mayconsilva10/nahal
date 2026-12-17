<?php

namespace App\Support\Quotes;

use App\Support\Demo\BusinessRepository;
use App\Support\Demo\QuoteRepository;
use App\Support\QuoteDeliveryFailed;
use App\Support\QuoteRecipients;

/**
 * Envia o orçamento ao cliente pelo WhatsApp e só marca como enviado se a mensagem chegou.
 * Usado no detalhe do orçamento e no "Enviar" do formulário aberto a partir de uma conversa.
 */
class QuoteSender
{
    public const NO_CLIENT = 'Este orçamento está sem cliente. Edite e escolha o cliente antes de enviar.';

    public function __construct(
        private QuoteRepository $quotes,
        private QuoteRecipients $recipients,
        private BusinessRepository $business,
    ) {}

    /**
     * @param  array<string, mixed>  $quote
     *
     * @throws QuoteDeliveryFailed
     */
    public function send(array $quote): void
    {
        if ($quote['client_id'] === null) {
            throw new QuoteDeliveryFailed(__(self::NO_CLIENT));
        }

        $this->recipients->deliver(
            $quote['client_id'],
            $quote['conversation_id'] ?? null,
            $this->quotes->whatsappMessage($quote, $this->business->profile()['business_name']),
        );

        $this->quotes->markAsSent($quote['id']);
    }
}
