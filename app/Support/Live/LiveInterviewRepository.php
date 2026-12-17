<?php

namespace App\Support\Live;

use App\Models\Organization;
use App\Support\Demo\BusinessRepository;
use App\Support\Demo\DemoStore;
use App\Support\Demo\InterviewRepository;
use App\Support\Demo\InterviewScript;

/**
 * Andamento da entrevista gravado na organização (o assistente de IA lê dali o que foi ensinado).
 */
class LiveInterviewRepository extends InterviewRepository
{
    public function __construct(DemoStore $store, BusinessRepository $business, InterviewScript $script, private Organization $organization)
    {
        parent::__construct($store, $business, $script);
    }

    protected function storedState(): array
    {
        return $this->organization->interview ?? [];
    }

    protected function storeState(?array $state): void
    {
        $this->organization->update(['interview' => $state]);
    }
}
