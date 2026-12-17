<?php

namespace App\Enums;

/**
 * O que gerou custo para a organização (base da medição de custos do admin).
 */
enum UsageEventType: string
{
    case AiCall = 'ai_call';
    case WhatsAppTemplate = 'whatsapp_template';
}
