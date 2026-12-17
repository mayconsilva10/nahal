<?php

namespace App\Support;

use App\Enums\UsageEventType;
use App\Models\Organization;
use App\Models\UsageEvent;

/**
 * Anota cada uso que gera custo (chamada de IA, template do WhatsApp) na organização que o gerou.
 */
class UsageMeter
{
    /**
     * Sem organização (demonstração) não há a quem cobrar, então nada é anotado.
     */
    public function record(?Organization $organization, UsageEventType $type, int $units = 1, ?int $tokens = null): ?UsageEvent
    {
        if ($organization === null) {
            return null;
        }

        return UsageEvent::create([
            'organization_id' => $organization->id,
            'type' => $type,
            'units' => max(1, $units),
            'tokens' => $tokens,
            'occurred_at' => now(),
        ]);
    }
}
