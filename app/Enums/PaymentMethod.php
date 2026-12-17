<?php

namespace App\Enums;

use App\Support\Localization;

/**
 * Forma como o cliente pagou.
 *
 * O valor guardado fica em português; a tela mostra o rótulo traduzido. Pix só existe no Brasil.
 */
enum PaymentMethod: string
{
    case Pix = 'Pix';
    case Cash = 'Dinheiro';
    case Card = 'Cartão';
    case Transfer = 'Transferência';
    case Other = 'Outro';

    /**
     * Rótulo no idioma da tela.
     */
    public function label(): string
    {
        return __($this->value);
    }

    /**
     * Formas de pagamento oferecidas no país (padrão: país da organização atual).
     *
     * @return list<self>
     */
    public static function availableIn(?string $country = null): array
    {
        $country ??= Localization::organizationCountry();

        return array_values(array_filter(
            self::cases(),
            fn (self $method): bool => $method !== self::Pix || $country === 'BR',
        ));
    }

    /**
     * Forma de pagamento já marcada ao registrar um pagamento: Pix no Brasil, dinheiro nos outros países.
     */
    public static function defaultIn(?string $country = null): self
    {
        return self::availableIn($country)[0] === self::Pix ? self::Pix : self::Cash;
    }

    /**
     * Opções para os campos de escolha (valor => rótulo traduzido), só as do país.
     *
     * @return array<string, string>
     */
    public static function options(?string $country = null): array
    {
        return collect(self::availableIn($country))->mapWithKeys(fn (self $method): array => [$method->value => $method->label()])->all();
    }
}
