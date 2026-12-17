<?php

namespace App\Support\WhatsApp;

use RuntimeException;

/**
 * A janela de 24 h está fechada: só é possível enviar templates aprovados.
 */
class ServiceWindowClosed extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('A janela de 24 horas desta conversa está fechada. Use um template aprovado para retomar o contato.');
    }
}
