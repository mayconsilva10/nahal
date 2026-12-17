<?php

namespace App\Support\Live;

use App\Models\Organization;
use App\Models\Service;
use App\Support\Demo\DemoStore;
use App\Support\Demo\ServiceRepository;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Serviços da organização gravados no banco.
 */
class LiveServiceRepository extends ServiceRepository
{
    use StoresCatalogInDatabase;

    public function __construct(DemoStore $store, private Organization $organization)
    {
        parent::__construct($store);
    }

    /**
     * @return HasMany<Service, Organization>
     */
    protected function records(): HasMany
    {
        return $this->organization->services();
    }
}
