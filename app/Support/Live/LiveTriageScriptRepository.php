<?php

namespace App\Support\Live;

use App\Models\Organization;
use App\Models\TriageScript;
use App\Support\Demo\DemoStore;
use App\Support\Demo\TriageScriptRepository;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Roteiros da ficha de triagem da organização gravados no banco.
 */
class LiveTriageScriptRepository extends TriageScriptRepository
{
    use StoresCatalogInDatabase;

    public function __construct(DemoStore $store, private Organization $organization)
    {
        parent::__construct($store);
    }

    /**
     * @return HasMany<TriageScript, Organization>
     */
    protected function records(): HasMany
    {
        return $this->organization->triageScripts();
    }
}
