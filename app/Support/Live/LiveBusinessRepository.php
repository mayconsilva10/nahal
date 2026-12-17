<?php

namespace App\Support\Live;

use App\Models\Organization;
use App\Support\Demo\BusinessRepository;
use App\Support\Demo\DemoStore;

/**
 * Perfil do negócio gravado na organização.
 */
class LiveBusinessRepository extends BusinessRepository
{
    /**
     * Campo do perfil => coluna da organização.
     */
    private const COLUMNS = [
        'owner_name' => 'owner_name',
        'business_name' => 'name',
        'activity' => 'activity',
        'city' => 'city',
        'region' => 'region',
        'phone' => 'phone',
        'email' => 'email',
        'services_summary' => 'services_summary',
        'legal_name' => 'legal_name',
        'document' => 'document',
        'instagram' => 'instagram',
        'facebook' => 'facebook',
        'website' => 'website',
        'zip_code' => 'zip_code',
        'street' => 'street',
        'address_number' => 'address_number',
        'address_complement' => 'address_complement',
        'neighborhood' => 'neighborhood',
        'share_address' => 'share_address',
        'knowledge_progress' => 'knowledge_progress',
    ];

    public function __construct(DemoStore $store, private Organization $organization)
    {
        parent::__construct($store);
    }

    public function update(array $changes): void
    {
        $attributes = [];

        foreach (self::COLUMNS as $field => $column) {
            if (array_key_exists($field, $changes)) {
                $attributes[$column] = $changes[$field];
            }
        }

        $this->organization->update($attributes);
    }

    protected function defaults(): array
    {
        return [
            'owner_name' => '',
            'owner_first_name' => '',
            'business_name' => '',
            'activity' => '',
            'city' => '',
            'region' => '',
            'phone' => '',
            'email' => '',
            'services_summary' => '',
            ...self::EMPTY_DETAILS,
            'knowledge_progress' => 0,
        ];
    }

    protected function stored(): array
    {
        $profile = [];

        foreach (self::COLUMNS as $field => $column) {
            if ($this->organization->{$column} !== null) {
                $profile[$field] = $this->organization->{$column};
            }
        }

        $profile['owner_first_name'] = str($profile['owner_name'] ?? '')->before(' ')->toString();

        return $profile;
    }
}
