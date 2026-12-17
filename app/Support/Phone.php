<?php

namespace App\Support;

/**
 * Telefones por país, pela regra simples de `config/serviceflow.php` (DDI e formatos do número nacional).
 *
 * O número digitado sem "+" é nacional (sem o DDI) e ganha o DDI do país da organização; com "+" já vem completo.
 * O wa_id do WhatsApp é o número completo só com dígitos (DDI + número), como chega no webhook.
 */
class Phone
{
    public static function digits(string $phone): string
    {
        return (string) preg_replace('/\D/', '', $phone);
    }

    /**
     * Número completo digitado com "+" (DDI incluído).
     */
    public static function isInternational(string $phone): bool
    {
        return str_starts_with(trim($phone), '+');
    }

    /**
     * Número nacional com um dos tamanhos aceitos no país ou número com "+" e de 8 a 15 dígitos.
     */
    public static function isValid(string $phone, ?string $country = null): bool
    {
        $digits = self::digits($phone);

        if (self::isInternational($phone)) {
            return strlen($digits) >= 8 && strlen($digits) <= 15;
        }

        return in_array(strlen($digits), self::lengths($country), true);
    }

    /**
     * wa_id principal de um telefone digitado (DDI + número) ou null quando não há dígitos.
     */
    public static function waId(string $phone, ?string $country = null): ?string
    {
        return self::waIdCandidates($phone, $country)[0] ?? null;
    }

    /**
     * Possíveis wa_id de um telefone digitado. O número nacional ganha o DDI do país. No Brasil os celulares valem
     * com e sem o nono dígito (`phone_ninth_digit`); no México, com e sem o "1" antigo (`phone_legacy_prefix`),
     * porque o WhatsApp às vezes identifica o número do jeito antigo.
     *
     * @return list<string>
     */
    public static function waIdCandidates(string $phone, ?string $country = null): array
    {
        $digits = self::digits($phone);

        if ($digits === '') {
            return [];
        }

        if (self::isInternational($phone) || ! in_array(strlen($digits), self::lengths($country), true)) {
            return [$digits];
        }

        $config = Localization::country(self::countryCode($country));
        $dial = self::digits($config['dial_code']);
        $candidates = [$dial.$digits];
        $legacyPrefix = (string) ($config['phone_legacy_prefix'] ?? '');

        if ($legacyPrefix !== '') {
            $candidates[] = $dial.$legacyPrefix.$digits;
        }

        if ($config['phone_ninth_digit'] ?? false) {
            if (strlen($digits) === 11 && $digits[2] === '9') {
                $candidates[] = $dial.substr($digits, 0, 2).substr($digits, 3);
            } elseif (strlen($digits) === 10 && in_array($digits[2], ['6', '7', '8', '9'], true)) {
                $candidates[] = $dial.substr($digits, 0, 2).'9'.substr($digits, 2);
            }
        }

        return $candidates;
    }

    /**
     * Telefone para exibir: no formato nacional quando é do país da organização ("(11) 98765-4321"), com o DDI quando é
     * de outro país atendido ("+34 612 34 56 78") e "+DDI..." nos demais.
     */
    public static function format(string $waId, ?string $country = null): string
    {
        $digits = self::digits($waId);
        $code = self::countryCode($country);

        if (($national = self::nationalNumber($digits, $code)) !== null) {
            return self::applyFormat($national, $code);
        }

        foreach (Localization::countries() as $otherCode => $config) {
            if ($otherCode !== $code && ($national = self::nationalNumber($digits, $otherCode)) !== null) {
                return $config['dial_code'].' '.self::applyFormat($national, $otherCode);
            }
        }

        return '+'.$digits;
    }

    /**
     * Link para abrir a conversa no WhatsApp.
     */
    public static function whatsAppLink(string $waId): string
    {
        return 'https://wa.me/'.self::digits($waId);
    }

    /**
     * Link para ligar.
     */
    public static function callLink(string $waId): string
    {
        return 'tel:+'.self::digits($waId);
    }

    /**
     * Máscara do campo de telefone (Alpine `x-mask`) no país.
     */
    public static function mask(?string $country = null): string
    {
        return Localization::country(self::countryCode($country))['phone_mask'];
    }

    /**
     * Exemplo de telefone do país, para placeholder e mensagens de erro.
     */
    public static function example(?string $country = null): string
    {
        return Localization::country(self::countryCode($country))['phone_example'];
    }

    /**
     * Número digitado no formato do país, para guardar: "19998765432" => "(19) 99876-5432". O número com "+" ou com
     * tamanho fora do país fica como foi digitado (sem espaços nas pontas).
     */
    public static function normalize(string $phone, ?string $country = null): string
    {
        $digits = self::digits($phone);
        $code = self::countryCode($country);

        if (self::isInternational($phone) || ! in_array(strlen($digits), self::lengths($code), true)) {
            return trim($phone);
        }

        return self::applyFormat($digits, $code);
    }

    /**
     * Expressão do Alpine `x-mask:dynamic` para o telefone do país. Com mais de um formato (Brasil com e sem o nono
     * dígito), o formato muda conforme a quantidade de dígitos; o menor ganha um 9 a mais para deixar digitar o próximo.
     */
    public static function maskExpression(?string $country = null): string
    {
        $formats = Localization::country(self::countryCode($country))['phone_formats'];
        usort($formats, fn (string $a, string $b): int => substr_count($a, '9') <=> substr_count($b, '9'));

        $shortest = array_shift($formats);
        $expression = "'".$shortest.($formats !== [] ? '9' : '')."'";
        $previousLength = substr_count($shortest, '9');

        foreach ($formats as $format) {
            $expression = "\$input.replace(/\\D/g, '').length > {$previousLength} ? '{$format}' : ({$expression})";
            $previousLength = substr_count($format, '9');
        }

        return $expression;
    }

    /**
     * Mensagem de telefone inválido com o exemplo do país.
     */
    public static function invalidMessage(?string $country = null): string
    {
        $code = self::countryCode($country);

        return $code === 'BR'
            ? __('Informe o WhatsApp com DDD, por exemplo :example.', ['example' => self::example($code)])
            : __('Informe o WhatsApp com o código de área, por exemplo :example.', ['example' => self::example($code)]);
    }

    /**
     * DDI do país ("+55").
     */
    public static function dialCode(?string $country = null): string
    {
        return Localization::country(self::countryCode($country))['dial_code'];
    }

    /**
     * Tamanhos aceitos do número nacional (a quantidade de 9 de cada formato).
     *
     * @return list<int>
     */
    public static function lengths(?string $country = null): array
    {
        $formats = Localization::country(self::countryCode($country))['phone_formats'];

        return array_values(array_unique(array_map(fn (string $format): int => substr_count($format, '9'), $formats)));
    }

    /**
     * Número nacional dentro de um wa_id do país, ou null quando o wa_id não é desse país.
     */
    private static function nationalNumber(string $digits, string $country): ?string
    {
        $config = Localization::country($country);
        $dial = self::digits($config['dial_code']);

        if (! str_starts_with($digits, $dial)) {
            return null;
        }

        $national = substr($digits, strlen($dial));
        $lengths = self::lengths($country);
        $legacyPrefix = (string) ($config['phone_legacy_prefix'] ?? '');

        if ($legacyPrefix !== '' && str_starts_with($national, $legacyPrefix) && in_array(strlen($national) - strlen($legacyPrefix), $lengths, true)) {
            $national = substr($national, strlen($legacyPrefix));
        }

        return in_array(strlen($national), $lengths, true) ? $national : null;
    }

    /**
     * Encaixa os dígitos no primeiro formato do país com o mesmo tamanho: "11987654321" => "(11) 98765-4321".
     */
    private static function applyFormat(string $national, string $country): string
    {
        foreach (Localization::country($country)['phone_formats'] as $format) {
            if (substr_count($format, '9') !== strlen($national)) {
                continue;
            }

            $position = 0;

            return (string) preg_replace_callback('/9/', function () use ($national, &$position): string {
                return $national[$position++];
            }, $format);
        }

        return $national;
    }

    /**
     * País informado ou, sem ele, o da organização atual.
     */
    private static function countryCode(?string $country): string
    {
        return $country !== null && array_key_exists($country, Localization::countries())
            ? $country
            : Localization::organizationCountry();
    }
}
