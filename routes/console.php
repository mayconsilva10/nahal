<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('billing:send-trial-warnings')->dailyAt('09:00');
Schedule::command('billing:pause-ended-trials')->hourly();

// Hospedagem compartilhada (sem processo sempre ligado): o agendador de cada minuto também esvazia a fila
// (mensagens do WhatsApp, sugestões de resposta). Ligado por QUEUE_WORK_VIA_SCHEDULER=true no .env do servidor.
if (config('queue.work_via_scheduler')) {
    Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=3')->everyMinute()->withoutOverlapping(5);
}
