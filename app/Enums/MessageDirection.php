<?php

namespace App\Enums;

/**
 * Sentido da mensagem: recebida do cliente ou enviada pelo negócio.
 */
enum MessageDirection: string
{
    case Inbound = 'inbound';
    case Outbound = 'outbound';
}
