<?php

namespace App\Enums;

/**
 * Situação de entrega de uma mensagem do WhatsApp.
 */
enum MessageStatus: string
{
    case Received = 'received';
    case Pending = 'pending';
    case Sent = 'sent';
    case Delivered = 'delivered';
    case Read = 'read';
    case Failed = 'failed';

    /**
     * Ordem de progresso, para não regredir quando a Meta entrega os status fora de ordem.
     */
    public function rank(): int
    {
        return match ($this) {
            self::Received, self::Pending => 0,
            self::Sent => 1,
            self::Delivered => 2,
            self::Read => 3,
            self::Failed => 4,
        };
    }
}
