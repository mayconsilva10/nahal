<?php

namespace App\Support\Triage;

use App\Enums\TriageFieldType;
use App\Support\IdDocument;
use Illuminate\Support\Str;

/**
 * Confere e padroniza as respostas da ficha de triagem conforme o tipo de cada pergunta.
 * A conferência é feita aqui, no servidor: o que a IA entendeu nunca é aceito sem passar por ela.
 */
class TriageAnswers
{
    public const VALUE_LIMIT = 300;

    public const PHOTO_RECEIVED = 'Foto recebida';

    private const YES = ['sim', 's', 'yes', 'true', 'tenho', 'tem', 'tinha', 'era', 'sí', 'si', 'tengo', 'tiene', 'tenía', 'tenia'];

    private const NO = ['não', 'nao', 'n', 'no', 'false', 'não tenho', 'nao tenho', 'não tem', 'nao tem', 'não tinha', 'nao tinha', 'no tengo', 'no tiene', 'no tenía', 'no tenia'];

    /**
     * Padroniza a resposta. Nulo quando não há o que guardar. O documento de identidade segue o país informado
     * (ou o da organização atual).
     *
     * @param  array<string, mixed>  $field
     * @return array{value: string, valid: bool}|null
     */
    public static function normalize(array $field, mixed $value, ?string $country = null): ?array
    {
        $text = Str::limit(trim((string) (is_scalar($value) ? $value : '')), self::VALUE_LIMIT, '');

        if ($text === '') {
            return null;
        }

        return match (TriageFieldType::tryFrom((string) ($field['type'] ?? '')) ?? TriageFieldType::Text) {
            TriageFieldType::Cpf => IdDocument::normalize($text, $country),
            TriageFieldType::Date => ['value' => self::date($text), 'valid' => true],
            TriageFieldType::YesNo => ['value' => self::yesNo($text), 'valid' => true],
            TriageFieldType::Choice => ['value' => self::choice($text, $field['options'] ?? []), 'valid' => true],
            TriageFieldType::Photo => null,
            default => ['value' => $text, 'valid' => true],
        };
    }

    /**
     * Datas reconhecidas viram dd/mm/aaaa; o resto ("março de 2023") fica como o cliente disse.
     */
    private static function date(string $text): string
    {
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $text, $parts) === 1) {
            [, $year, $month, $day] = $parts;
        } elseif (preg_match('/^(\d{1,2})[\/.\-](\d{1,2})[\/.\-](\d{4}|\d{2})$/', $text, $parts) === 1) {
            [, $day, $month, $year] = $parts;

            if (strlen($year) === 2) {
                $year = ((int) $year <= (int) now()->format('y') ? '20' : '19').$year;
            }
        } else {
            return $text;
        }

        return checkdate((int) $month, (int) $day, (int) $year)
            ? sprintf('%02d/%02d/%04d', $day, $month, $year)
            : $text;
    }

    private static function yesNo(string $text): string
    {
        $normalized = mb_strtolower(rtrim($text, '.!'));

        return match (true) {
            in_array($normalized, self::YES, true) => 'Sim',
            in_array($normalized, self::NO, true) => 'Não',
            default => $text,
        };
    }

    private static function choice(string $text, mixed $options): string
    {
        foreach (is_array($options) ? $options : [] as $option) {
            if (mb_strtolower(trim((string) $option)) === mb_strtolower($text)) {
                return (string) $option;
            }
        }

        return $text;
    }
}
