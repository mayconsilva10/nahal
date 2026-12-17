<?php

namespace App\Support\Ai;

use RuntimeException;

/**
 * Falha ao chamar o provedor de IA (sem credencial, erro de rede, resposta inválida...).
 */
class AiRequestFailed extends RuntimeException {}
