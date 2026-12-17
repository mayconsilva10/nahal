<?php

namespace App\Enums;

/**
 * Situação da conexão de um número de WhatsApp com a organização.
 */
enum WhatsAppAccountStatus: string
{
    case Connected = 'connected';
    case Pending = 'pending';
    case Disconnected = 'disconnected';
    case Error = 'error';

    public function label(): string
    {
        return match ($this) {
            self::Connected => __('Conectado'),
            self::Pending => __('Pendente'),
            self::Disconnected => __('Desconectado'),
            self::Error => __('Com erro'),
        };
    }
}
