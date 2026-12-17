<?php

namespace App\Console\Commands;

use App\Models\Organization;
use App\Notifications\TrialEndingNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

/**
 * Envia uma vez só, a partir do 10º dia do teste grátis, o e-mail com os dias que faltam e o preço do plano.
 * Agendado todo dia em `routes/console.php`.
 */
class SendTrialEndingWarnings extends Command
{
    /**
     * @var string
     */
    protected $signature = 'billing:send-trial-warnings';

    /**
     * @var string
     */
    protected $description = 'Envia o aviso de fim do teste grátis (10º dia) às organizações que ainda não o receberam';

    public function handle(): int
    {
        $sent = 0;

        Organization::query()->awaitingTrialWarning()->with('users')->lazyById()->each(function (Organization $organization) use (&$sent): void {
            Notification::send($organization->users, new TrialEndingNotification($organization, $organization->trialDaysLeft()));
            $organization->forceFill(['trial_warning_sent_at' => now()])->save();
            $sent++;
        });

        $this->info("Avisos enviados: {$sent}");

        return self::SUCCESS;
    }
}
