<?php

namespace App\Support\Auth;

/**
 * Provedores de login social que o ServiceFlow conhece. Um provedor só aparece (botão e rota)
 * quando as credenciais dele estão no `.env` (`config/services.php`).
 */
class SocialProviders
{
    /**
     * Provedores suportados e o nome que a pessoa reconhece.
     *
     * @var array<string, string>
     */
    public const SUPPORTED = [
        'google' => 'Google',
        'facebook' => 'Facebook',
        'apple' => 'Apple',
    ];

    /**
     * Provedores cujo nome é feminino em português ("a Apple").
     *
     * @var array<string, bool>
     */
    private const FEMININE = ['apple' => true];

    /**
     * @return list<string>
     */
    public static function supported(): array
    {
        return array_keys(self::SUPPORTED);
    }

    /**
     * Provedores com credencial configurada, na ordem em que os botões aparecem.
     *
     * @return list<string>
     */
    public static function enabled(): array
    {
        return array_values(array_filter(self::supported(), self::isEnabled(...)));
    }

    public static function isEnabled(string $provider): bool
    {
        if (! array_key_exists($provider, self::SUPPORTED) || blank(config("services.{$provider}.client_id"))) {
            return false;
        }

        if (filled(config("services.{$provider}.client_secret"))) {
            return true;
        }

        // A Apple dispensa client_secret fixo: ele é gerado a partir da chave .p8.
        return $provider === 'apple'
            && filled(config('services.apple.team_id'))
            && filled(config('services.apple.key_id'))
            && filled(config('services.apple.private_key'));
    }

    /**
     * A Apple devolve a pessoa por POST vindo de outro site (`form_post`): sem o cookie da sessão, o fluxo é
     * `stateless()` e o `nonce` viaja num cookie criptografado (`cookieNonce()`), conferido no retorno.
     */
    public static function returnsByPost(string $provider): bool
    {
        return $provider === 'apple';
    }

    public static function label(string $provider): string
    {
        return self::SUPPORTED[$provider] ?? ucfirst($provider);
    }

    /**
     * Nome com artigo, para frases como "entrar com o Google" ou "entrar com a Apple".
     */
    public static function labelWithArticle(string $provider): string
    {
        $article = (self::FEMININE[$provider] ?? false) ? 'a' : 'o';

        return __($article.' '.self::label($provider));
    }
}
