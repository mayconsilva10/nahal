<?php

namespace App\Support;

/**
 * Documento de identidade pedido na ficha de triagem, conforme o país da organização: CPF (Brasil), CURP (México),
 * cédula (Colômbia) e DNI ou NIE (Espanha). O nome vem de `config/serviceflow.php` (`id_document`); a conferência,
 * o formato e a máscara ficam aqui, por país.
 */
class IdDocument
{
    private const SPANISH_LETTERS = 'TRWAGMYFPDXBNJZSQVHLCKE';

    /**
     * Nome do documento no país ("CPF", "CURP", "Cédula", "DNI/NIE").
     */
    public static function label(?string $country = null): string
    {
        return Localization::country(self::countryCode($country))['id_document'];
    }

    /**
     * Confere o documento no formato do país.
     */
    public static function isValid(string $value, ?string $country = null): bool
    {
        return match (self::countryCode($country)) {
            'MX' => preg_match('/^[A-Z]{4}\d{6}[HMX][A-Z]{5}[A-Z\d]\d$/', self::compact($value)) === 1,
            'CO' => preg_match('/^\d{6,10}$/', Phone::digits($value)) === 1 && preg_match('/^[\d.\s-]+$/', trim($value)) === 1,
            'ES' => self::isValidSpanish(self::compact($value)),
            default => self::isValidCpf($value),
        };
    }

    /**
     * Resposta conferida e no formato do país; a inválida fica como o cliente escreveu.
     *
     * @return array{value: string, valid: bool}
     */
    public static function normalize(string $value, ?string $country = null): array
    {
        $code = self::countryCode($country);

        if (! self::isValid($value, $code)) {
            return ['value' => $value, 'valid' => false];
        }

        return ['value' => match ($code) {
            'MX', 'ES' => self::compact($value),
            'CO' => number_format((int) Phone::digits($value), 0, ',', '.'),
            default => self::formatCpf(Phone::digits($value)),
        }, 'valid' => true];
    }

    /**
     * Documento escondido na ficha. CPF com só o meio à mostra ("***.456.789-**"); nos demais, só os 4 últimos
     * caracteres ("**************RN09").
     */
    public static function mask(string $value, ?string $country = null): string
    {
        if (self::countryCode($country) === 'BR') {
            $digits = Phone::digits($value);

            return strlen($digits) === 11
                ? '***.'.substr($digits, 3, 3).'.'.substr($digits, 6, 3).'-**'
                : $value;
        }

        $characters = self::compact($value);

        return strlen($characters) > 4
            ? str_repeat('*', strlen($characters) - 4).substr($characters, -4)
            : $value;
    }

    /**
     * Confere os dígitos verificadores do CPF.
     */
    public static function isValidCpf(string $cpf): bool
    {
        $digits = Phone::digits($cpf);

        if (strlen($digits) !== 11 || preg_match('/^(\d)\1{10}$/', $digits) === 1) {
            return false;
        }

        for ($position = 9; $position < 11; $position++) {
            $sum = 0;

            for ($index = 0; $index < $position; $index++) {
                $sum += (int) $digits[$index] * (($position + 1) - $index);
            }

            if ((int) $digits[$position] !== ((10 * $sum) % 11) % 10) {
                return false;
            }
        }

        return true;
    }

    private static function formatCpf(string $digits): string
    {
        return substr($digits, 0, 3).'.'.substr($digits, 3, 3).'.'.substr($digits, 6, 3).'-'.substr($digits, 9, 2);
    }

    /**
     * DNI (8 números e a letra) ou NIE (X, Y ou Z, 7 números e a letra), com a letra de controle conferida.
     */
    private static function isValidSpanish(string $document): bool
    {
        if (preg_match('/^([XYZ]\d{7}|\d{8})([A-Z])$/', $document, $parts) !== 1) {
            return false;
        }

        $number = (int) strtr($parts[1], ['X' => '0', 'Y' => '1', 'Z' => '2']);

        return self::SPANISH_LETTERS[$number % 23] === $parts[2];
    }

    /**
     * Letras maiúsculas e números, sem pontos, traços e espaços.
     */
    private static function compact(string $value): string
    {
        return (string) preg_replace('/[^A-Z0-9]/', '', mb_strtoupper($value));
    }

    private static function countryCode(?string $country): string
    {
        return $country !== null && array_key_exists($country, Localization::countries())
            ? $country
            : Localization::organizationCountry();
    }
}
