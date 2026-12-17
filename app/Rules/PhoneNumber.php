<?php

namespace App\Rules;

use App\Support\Localization;
use App\Support\Phone;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * Telefone no formato do país (tamanhos de `config/serviceflow.php`). Sem país, vale o da organização atual.
 * Com `$allowInternational`, aceita também o número completo com "+" (cliente de outro país). Com `$anyCountry`
 * (país ainda não escolhido), aceita o formato de qualquer país atendido.
 */
class PhoneNumber implements ValidationRule
{
    public function __construct(public ?string $country = null, public bool $allowInternational = false, public bool $anyCountry = false) {}

    /**
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $phone = is_string($value) ? $value : '';
        $isInternational = Phone::isInternational($phone);

        $countries = $this->anyCountry ? array_keys(Localization::countries()) : [$this->country];
        $matchesCountry = collect($countries)->contains(fn (?string $country): bool => Phone::isValid($phone, $country));

        if (($isInternational && ! $this->allowInternational) || ! $matchesCountry) {
            $fail(Phone::invalidMessage($this->country));
        }
    }
}
