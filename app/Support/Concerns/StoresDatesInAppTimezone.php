<?php

namespace App\Support\Concerns;

use Carbon\CarbonInterface;

/**
 * Grava as datas sempre no fuso do sistema (`app.timezone`), mesmo quando chegam no fuso da organização
 * (a agenda monta os horários no fuso de quem usa). Sem isso, o Eloquent gravaria o horário "de relógio"
 * do outro fuso e o compromisso mudaria de hora ao ser lido.
 */
trait StoresDatesInAppTimezone
{
    /**
     * @param  mixed  $value
     */
    public function fromDateTime($value): ?string
    {
        if ($value instanceof CarbonInterface) {
            $value = $value->copy()->setTimezone(config('app.timezone'));
        }

        return parent::fromDateTime($value);
    }
}
