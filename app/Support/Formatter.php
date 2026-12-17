<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Str;
use NumberFormatter;

/**
 * Formatação pelo país da organização (moeda e números) e pelo idioma da tela (datas e nomes de dias e meses).
 */
class Formatter
{
    /** @var array<string, NumberFormatter> */
    private static array $currencyFormatters = [];

    /**
     * Formata um valor na moeda local do país da organização: 1234.5 => "R$ 1.234,50" (Brasil), "$1,234.50" (México),
     * "1.234,50 €" (Espanha). Negativos ganham "- " na frente.
     */
    public static function money(int|float $value, ?string $country = null): string
    {
        $country = self::countryCode($country);
        $formatted = self::currencyFormatter($country)->formatCurrency(abs($value), Localization::country($country)['local_currency']);

        return ($value < 0 ? '- ' : '').self::normalizeSpaces((string) $formatted);
    }

    /**
     * Preço da assinatura do ServiceFlow em uma moeda qualquer (não a moeda local), nos números do país:
     * 69 BRL => "R$ 69" (Brasil), 14 USD => "USD 14" (México), 14 EUR => "14 €" (Espanha). Sem centavos quando inteiro.
     */
    public static function subscriptionPrice(int|float $amount, string $currency, ?string $country = null): string
    {
        $formatter = new NumberFormatter(self::numberLocale(self::countryCode($country)), NumberFormatter::CURRENCY);
        $formatter->setAttribute(NumberFormatter::FRACTION_DIGITS, fmod((float) $amount, 1.0) === 0.0 ? 0 : 2);

        return self::normalizeSpaces((string) $formatter->formatCurrency((float) $amount, $currency));
    }

    /**
     * Valor para campos de formulário, sem o símbolo da moeda: 1234.5 => "1.234,50" (Brasil) ou "1,234.50" (México).
     * Nulo vira vazio.
     */
    public static function moneyInput(int|float|null $value, ?string $country = null): string
    {
        if ($value === null) {
            return '';
        }

        [$decimal, $grouping] = self::separators($country);

        return number_format($value, Localization::country(self::countryCode($country))['money_decimals'], $decimal, $grouping);
    }

    /**
     * Símbolo da moeda local para rótulos de campos: "R$" (Brasil), "$" (México e Colômbia), "€" (Espanha).
     */
    public static function currencySymbol(?string $country = null): string
    {
        return self::currencyFormatter(self::countryCode($country))->getSymbol(NumberFormatter::CURRENCY_SYMBOL);
    }

    /**
     * Máscara de valor do Alpine (x-mask:dynamic) com os separadores e as casas decimais do país:
     * "$money($input, ',', '.', 2)" no Brasil, "$money($input, '.', ',', 2)" no México.
     */
    public static function moneyMask(?string $country = null): string
    {
        [$decimal, $grouping] = self::separators($country);
        $decimals = Localization::country(self::countryCode($country))['money_decimals'];

        return "\$money(\$input, '{$decimal}', '{$grouping}', {$decimals})";
    }

    /**
     * Lê um valor digitado no formato do país: "1.234,50" => 1234.5 (Brasil) ou "1,234.50" => 1234.5 (México).
     * Ignora o símbolo da moeda e espaços. Retorna nulo se não for um número válido.
     */
    public static function parseMoney(string $value, ?string $country = null): ?float
    {
        [$decimal, $grouping] = self::separators($country);
        $value = trim((string) preg_replace('/[^\d'.preg_quote($decimal.$grouping, '/').']/u', '', $value));
        $pattern = '/^(\d{1,3}('.preg_quote($grouping, '/').'\d{3})+|\d+)('.preg_quote($decimal, '/').'\d{1,2})?$/';

        if (! preg_match($pattern, $value)) {
            return null;
        }

        return (float) str_replace([$grouping, $decimal], ['', '.'], $value);
    }

    /**
     * Formata uma data: "12/12/2026" (dia/mês/ano em todos os países atendidos).
     */
    public static function date(CarbonInterface $date): string
    {
        return $date->format('d/m/Y');
    }

    /**
     * Formata um horário no fuso da organização: "08:00".
     */
    public static function time(CarbonInterface $date): string
    {
        return Localization::inOrganizationTimezone($date)->format('H:i');
    }

    /**
     * Formata data e hora: "12/12/2026 às 08:00" ("12/12/2026 a las 08:00").
     */
    public static function dateTime(CarbonInterface $date): string
    {
        $date = Localization::inOrganizationTimezone($date);

        return __(':date às :time', ['date' => self::date($date), 'time' => self::time($date)]);
    }

    /**
     * Data por extenso curta: "12 de dezembro" ("12 de diciembre").
     */
    public static function longDate(CarbonInterface $date): string
    {
        return __(':day de :month', ['day' => $date->day, 'month' => self::monthName($date)]);
    }

    /**
     * Mês por extenso: "dezembro de 2026" ("diciembre de 2026").
     */
    public static function month(CarbonInterface $date): string
    {
        return __(':month de :year', ['month' => self::monthName($date), 'year' => $date->year]);
    }

    /**
     * Só o nome do mês, em minúsculas: "dezembro" ("diciembre").
     */
    public static function monthName(CarbonInterface $date): string
    {
        return mb_strtolower(self::localized($date)->monthName);
    }

    /**
     * Nome do dia da semana: "Segunda-feira" ("Lunes").
     */
    public static function weekday(CarbonInterface $date): string
    {
        return Str::ucfirst(self::localized($date)->dayName);
    }

    /**
     * Dia e horário curtos para avisos e mensagens: "quarta, 16/12 às 10:00" ("miércoles, 16/12 a las 10:00").
     */
    public static function dayAndTime(CarbonInterface $date): string
    {
        $date = Localization::inOrganizationTimezone($date);

        return __(':weekday, :date às :time', [
            'weekday' => mb_strtolower(explode('-', self::weekday($date))[0]),
            'date' => $date->format('d/m'),
            'time' => self::time($date),
        ]);
    }

    /**
     * Data relativa para listas: "09:24" (hoje), "Ontem", "Seg" (esta semana) ou "05/12/2026".
     */
    public static function relative(CarbonInterface $date): string
    {
        $date = Localization::inOrganizationTimezone($date);

        if ($date->isToday()) {
            return self::time($date);
        }

        if ($date->isYesterday()) {
            return __('Ontem');
        }

        if ($date->greaterThan(Localization::now()->subDays(6)->startOfDay())) {
            return Str::ucfirst(rtrim(self::localized($date)->shortDayName, '.'));
        }

        return self::date($date);
    }

    /**
     * Iniciais de um nome: "Carlos Souza" => "CS".
     */
    public static function initials(string $name): string
    {
        $words = array_values(array_filter(explode(' ', trim($name))));

        if ($words === []) {
            return '?';
        }

        $first = Str::substr($words[0], 0, 1);
        $last = count($words) > 1 ? Str::substr($words[count($words) - 1], 0, 1) : '';

        return Str::upper($first.$last);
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

    /**
     * Formatação de números no idioma do país: "pt_BR", "es_MX", "es_CO", "es_ES".
     */
    private static function numberLocale(string $country): string
    {
        return Str::before(Localization::country($country)['locale'], '_').'_'.$country;
    }

    private static function currencyFormatter(string $country): NumberFormatter
    {
        if (! isset(self::$currencyFormatters[$country])) {
            $formatter = new NumberFormatter(self::numberLocale($country), NumberFormatter::CURRENCY);
            $formatter->setAttribute(NumberFormatter::FRACTION_DIGITS, Localization::country($country)['money_decimals']);
            self::$currencyFormatters[$country] = $formatter;
        }

        return self::$currencyFormatters[$country];
    }

    /**
     * Separadores decimal e de milhar do país: [",", "."] no Brasil, [".", ","] no México.
     *
     * @return array{0: string, 1: string}
     */
    private static function separators(?string $country): array
    {
        $formatter = self::currencyFormatter(self::countryCode($country));

        return [
            $formatter->getSymbol(NumberFormatter::MONETARY_SEPARATOR_SYMBOL),
            self::normalizeSpaces($formatter->getSymbol(NumberFormatter::MONETARY_GROUPING_SEPARATOR_SYMBOL)),
        ];
    }

    /**
     * Troca os espaços especiais do ICU (não separáveis) por espaços comuns.
     */
    private static function normalizeSpaces(string $value): string
    {
        return str_replace(["\u{00A0}", "\u{202F}"], ' ', $value);
    }

    /**
     * A data com os nomes de dias e meses no idioma da tela.
     */
    private static function localized(CarbonInterface $date): CarbonInterface
    {
        return $date->copy()->locale(app()->getLocale());
    }
}
