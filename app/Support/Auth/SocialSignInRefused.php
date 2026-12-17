<?php

namespace App\Support\Auth;

use RuntimeException;

/**
 * O login social funcionou no provedor, mas não dá para entrar com segurança. A mensagem é mostrada à pessoa.
 */
class SocialSignInRefused extends RuntimeException
{
    public static function emailInUse(string $provider): self
    {
        $label = SocialProviders::label($provider);

        return new self(__('Já existe uma conta com este e-mail. Entre com seu e-mail e senha; depois você poderá ligar sua conta :provider.', ['provider' => $label]));
    }

    public static function usedByAnotherAccount(string $provider): self
    {
        $label = SocialProviders::label($provider);

        return new self(__('Esta conta :provider já é usada por outra conta do ServiceFlow. Entre com ela ou use outra conta :provider.', ['provider' => $label]));
    }

    public static function alreadyLinked(string $provider): self
    {
        $label = SocialProviders::label($provider);

        return new self(__('Você já ligou uma conta :provider. Desligue a que está ligada antes de ligar outra.', ['provider' => $label]));
    }
}
