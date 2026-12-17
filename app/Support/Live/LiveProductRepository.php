<?php

namespace App\Support\Live;

use App\Models\Organization;
use App\Models\Product;
use App\Support\Demo\DemoStore;
use App\Support\Demo\ProductRepository;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Produtos da organização gravados no banco.
 */
class LiveProductRepository extends ProductRepository
{
    use StoresCatalogInDatabase;

    public function __construct(DemoStore $store, private Organization $organization)
    {
        parent::__construct($store);
    }

    /**
     * @return HasMany<Product, Organization>
     */
    protected function records(): HasMany
    {
        return $this->organization->products();
    }
}
