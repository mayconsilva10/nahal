<?php

namespace App\Notifications;

use App\Models\Organization;
use App\Support\Billing\Plan;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * Aviso do 10º dia do teste grátis: quantos dias faltam e o preço do plano na moeda do cliente.
 * Sai no idioma do usuário (`User::preferredLocale`).
 */
class TrialEndingNotification extends Notification
{
    use Queueable;

    public function __construct(public Organization $organization, public int $daysLeft) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Seu teste grátis está acabando'))
            ->greeting(__('Olá, :name!', ['name' => Str::before((string) $notifiable->name, ' ')]))
            ->line(trans_choice('Falta :count dia. Gostou?|Faltam :count dias. Gostou?', $this->daysLeft))
            ->line(__('Continue por :price/mês.', ['price' => Plan::formattedPriceFor($this->organization)]))
            ->action(__('Abrir o ServiceFlow'), route('inicio'));
    }
}
