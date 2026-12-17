<?php

namespace App\Support\WhatsApp;

use RuntimeException;
use Throwable;

/**
 * Falha ao chamar a Cloud API (rede, token inválido, número não permitido...). Nunca contém o token.
 */
class WhatsAppRequestFailed extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $details  Corpo "error" devolvido pela Graph API.
     */
    public function __construct(string $message, public readonly array $details = [], ?Throwable $previous = null)
    {
        parent::__construct($message, (int) ($details['code'] ?? 0), $previous);
    }
}
