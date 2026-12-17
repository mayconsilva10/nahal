<?php

namespace App\Support\Live;

use App\Models\Organization;
use App\Support\Demo\AssistantSettingsRepository;
use App\Support\Demo\DemoStore;

/**
 * Permissões do assistente gravadas na organização (o assistente das conversas lê dali).
 */
class LiveAssistantSettingsRepository extends AssistantSettingsRepository
{
    public function __construct(DemoStore $store, private Organization $organization)
    {
        parent::__construct($store);
    }

    protected function storedPermissions(): array
    {
        return $this->organization->assistant_permissions ?? [];
    }

    protected function storePermissions(array $permissions): void
    {
        $this->organization->update(['assistant_permissions' => $permissions]);
    }
}
