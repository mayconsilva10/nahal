<?php

namespace App\Support;

use App\Support\Ai\AiContext;
use App\Support\Live\CurrentOrganization;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Idiomas e países atendidos (definidos em `config/serviceflow.php`).
 */
class Localization
{
    /**
     * @return array<string, string> código do idioma => nome no próprio idioma
     */
    public static function locales(): array
    {
        return config('serviceflow.locales');
    }

    public static function defaultLocale(): string
    {
        return config('serviceflow.default_locale');
    }

    /**
     * Idioma em que o assistente fala com os clientes da organização atual (mensagens enviadas ao cliente final,
     * como o orçamento, e respostas da IA). Fora das telas (filas), vale a organização informada à IA (`AiContext::for`).
     * Sem organização, o idioma da tela.
     */
    public static function assistantLocale(): string
    {
        $current = app(CurrentOrganization::class);
        $organization = app(AiContext::class)->explicitOrganization() ?? $current->get() ?? $current->ofSignedInUser();
        $locale = $organization?->assistant_locale;

        return self::isSupportedLocale($locale) ? $locale : app()->getLocale();
    }

    /**
     * País da organização atual (ou da organização de quem está logado). Sem organização, o país padrão.
     */
    public static function organizationCountry(): string
    {
        $current = app(CurrentOrganization::class);
        $country = ($current->get() ?? $current->ofSignedInUser())?->country;

        return array_key_exists((string) $country, self::countries()) ? $country : self::defaultCountry();
    }

    /**
     * Fuso da organização atual (agenda, horários livres e "hoje"). Fora das telas (filas), vale a organização
     * informada à IA. Sem organização ou com fuso inválido, o fuso do país (ou o do sistema).
     */
    public static function organizationTimezone(): string
    {
        $organization = app(AiContext::class)->organization();
        $timezone = $organization?->timezone;

        if (is_string($timezone) && in_array($timezone, timezone_identifiers_list(), true)) {
            return $timezone;
        }

        return $organization !== null
            ? self::country($organization->country)['timezone']
            : config('app.timezone');
    }

    /**
     * Agora, no fuso da organização. As datas continuam gravadas no fuso do sistema (`app.timezone`);
     * só a conta de "hoje", dos horários e a exibição usam o fuso da organização.
     */
    public static function now(): Carbon
    {
        return now(self::organizationTimezone());
    }

    /**
     * A mesma data e hora vista no fuso da organização.
     */
    public static function inOrganizationTimezone(CarbonInterface $date): CarbonInterface
    {
        return $date->copy()->setTimezone(self::organizationTimezone());
    }

    public static function isSupportedLocale(?string $locale): bool
    {
        return $locale !== null && array_key_exists($locale, self::locales());
    }

    /**
     * Primeiro idioma do navegador que o sistema atende (aceita "es-MX" como "es" e "pt" como "pt_BR");
     * sem nenhum, o idioma padrão.
     */
    public static function fromBrowser(Request $request): string
    {
        $supported = array_keys(self::locales());

        foreach ($request->getLanguages() as $language) {
            $normalized = str_replace('-', '_', $language);

            foreach ($supported as $locale) {
                if (Str::lower($normalized) === Str::lower($locale)) {
                    return $locale;
                }
            }

            $primary = Str::lower(Str::before($normalized, '_'));

            foreach ($supported as $locale) {
                if ($primary === Str::lower(Str::before($locale, '_'))) {
                    return $locale;
                }
            }
        }

        return self::defaultLocale();
    }

    /**
     * @return array<string, array{name: string, locale: string, currency: string, local_currency: string, money_decimals: int, dial_code: string, timezone: string, phone_mask: string, phone_example: string, id_document: string, phone_formats: list<string>, phone_ninth_digit?: bool, phone_legacy_prefix?: string}>
     */
    public static function countries(): array
    {
        return config('serviceflow.countries');
    }

    public static function defaultCountry(): string
    {
        return config('serviceflow.default_country');
    }

    /**
     * @return array{name: string, locale: string, currency: string, local_currency: string, money_decimals: int, dial_code: string, timezone: string, phone_mask: string, phone_example: string, id_document: string, phone_formats: list<string>, phone_ninth_digit?: bool, phone_legacy_prefix?: string}
     */
    public static function country(?string $code): array
    {
        return self::countries()[$code] ?? self::countries()[self::defaultCountry()];
    }

    /**
     * País sugerido para quem usa este idioma: o primeiro país configurado com ele.
     */
    public static function countryForLocale(string $locale): string
    {
        foreach (self::countries() as $code => $country) {
            if ($country['locale'] === $locale) {
                return $code;
            }
        }

        return self::defaultCountry();
    }

    /**
     * País já marcado na tela quando o idioma só é falado em um dos países atendidos (português: Brasil);
     * para o espanhol, a pessoa escolhe.
     */
    public static function preselectedCountry(string $locale): ?string
    {
        $countriesWithLocale = array_keys(array_filter(
            self::countries(),
            fn (array $country): bool => $country['locale'] === $locale,
        ));

        return count($countriesWithLocale) === 1 ? $countriesWithLocale[0] : null;
    }

    /**
     * Dados da organização que dependem do país: moeda, fuso e idioma do assistente.
     * O idioma do assistente segue o da interface de quem criou a conta.
     *
     * @return array{country: string, currency: string, timezone: string, assistant_locale: string}
     */
    public static function organizationDefaults(string $countryCode, string $creatorLocale): array
    {
        $country = self::country($countryCode);

        return [
            'country' => array_key_exists($countryCode, self::countries()) ? $countryCode : self::defaultCountry(),
            'currency' => $country['currency'],
            'timezone' => $country['timezone'],
            'assistant_locale' => self::isSupportedLocale($creatorLocale) ? $creatorLocale : $country['locale'],
        ];
    }
}
