<?php

namespace App\Console\Commands;

use App\Enums\PlanPauseReason;
use App\Models\Organization;
use Illuminate\Console\Command;

/**
 * Grava a pausa das organizações cujo teste grátis acabou sem assinatura (o assistente já para na hora em que o teste
 * acaba; o comando deixa a situação gravada para o admin e os relatórios). Agendado a cada hora em `routes/console.php`.
 */
class PauseEndedTrials extends Command
{
    /**
     * @var string
     */
    protected $signature = 'billing:pause-ended-trials';

    /**
     * @var string
     */
    protected $description = 'Pausa o assistente das organizações cujo teste grátis acabou sem assinatura';

    public function handle(): int
    {
        $paused = 0;

        Organization::query()->withEndedTrial()->lazyById()->each(function (Organization $organization) use (&$paused): void {
            $organization->pausePlan(PlanPauseReason::TrialEnded);
            $paused++;
        });

        $this->info("Organizações pausadas: {$paused}");

        return self::SUCCESS;
    }
}
