<?php

namespace App\Support;

use RuntimeException;

/**
 * O orçamento (ou o lembrete) não chegou ao cliente. A mensagem é para o prestador ler.
 */
class QuoteDeliveryFailed extends RuntimeException {}
