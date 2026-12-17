<?php

namespace App\Support\Auth;

use App\Models\Organization;
use App\Models\SocialAccount;
use App\Models\User;
use App\Support\Localization;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Socialite\Contracts\User as ProviderUser;

/**
 * Acha (ou cria) o usuário do ServiceFlow a partir da conta do Google, Facebook ou Apple:
 *
 * 1. conta do provedor já ligada → o mesmo usuário;
 * 2. e-mail **verificado pelo provedor** igual ao de um usuário → liga a conta a ele;
 * 3. senão cria o usuário e uma organização provisória, que pede os dados do negócio depois.
 *
 * Sem e-mail (Facebook permite negar) a conta nasce sem ele e "Complete seu cadastro" pede o e-mail. Sem nome
 * (a Apple só manda no primeiro login) o nome fica vazio e a mesma tela pergunta. O e-mail "relay" privado da Apple é aceito.
 *
 * E-mail não verificado nunca junta contas: quem já tem conta com aquele e-mail entra com e-mail e senha.
 */
class SocialSignIn
{
    /**
     * @throws SocialSignInRefused
     */
    public function resolve(string $provider, ProviderUser $providerUser): User
    {
        $providerUserId = (string) $providerUser->getId();
        $email = filled($providerUser->getEmail()) ? Str::lower(trim($providerUser->getEmail())) : null;
        $emailIsVerified = $email !== null && $this->providerVerifiedEmail($providerUser);

        return DB::transaction(function () use ($provider, $providerUser, $providerUserId, $email, $emailIsVerified): User {
            $account = SocialAccount::query()
                ->where('provider', $provider)
                ->where('provider_user_id', $providerUserId)
                ->first();

            if ($account !== null) {
                $account->update(['email' => $email ?? $account->email, 'avatar_url' => $providerUser->getAvatar() ?? $account->avatar_url]);

                return $account->user;
            }

            $existingUser = $email === null ? null : User::query()->where('email', $email)->first();

            if ($existingUser !== null) {
                return $this->linkToExistingUser($existingUser, $provider, $providerUser, $providerUserId, $email, $emailIsVerified);
            }

            return $this->createUser($provider, $providerUser, $providerUserId, $email, $emailIsVerified);
        });
    }

    /**
     * Liga a conta do provedor a quem já entrou (tela "Como você entra"). Ligar de novo a mesma conta não muda nada.
     *
     * @throws SocialSignInRefused
     */
    public function link(User $user, string $provider, ProviderUser $providerUser): SocialAccount
    {
        $providerUserId = (string) $providerUser->getId();
        $email = filled($providerUser->getEmail()) ? Str::lower(trim($providerUser->getEmail())) : null;

        return DB::transaction(function () use ($user, $provider, $providerUser, $providerUserId, $email): SocialAccount {
            $account = SocialAccount::query()
                ->where('provider', $provider)
                ->where('provider_user_id', $providerUserId)
                ->first();

            if ($account !== null && $account->user_id !== $user->id) {
                throw SocialSignInRefused::usedByAnotherAccount($provider);
            }

            if ($account === null && $user->socialAccounts()->where('provider', $provider)->exists()) {
                throw SocialSignInRefused::alreadyLinked($provider);
            }

            $account ??= $user->socialAccounts()->make([
                'provider' => $provider,
                'provider_user_id' => $providerUserId,
            ]);

            $account->fill([
                'email' => $email ?? $account->email,
                'avatar_url' => $providerUser->getAvatar() ?? $account->avatar_url,
            ])->save();

            if ($user->avatar_url === null && $account->avatar_url !== null) {
                $user->forceFill(['avatar_url' => $account->avatar_url])->save();
            }

            return $account;
        });
    }

    /**
     * @throws SocialSignInRefused
     */
    private function linkToExistingUser(User $user, string $provider, ProviderUser $providerUser, string $providerUserId, string $email, bool $emailIsVerified): User
    {
        if (! $emailIsVerified || $user->socialAccounts()->where('provider', $provider)->exists()) {
            throw SocialSignInRefused::emailInUse($provider);
        }

        $user->socialAccounts()->create([
            'provider' => $provider,
            'provider_user_id' => $providerUserId,
            'email' => $email,
            'avatar_url' => $providerUser->getAvatar(),
        ]);

        $user->forceFill([
            'email_verified_at' => $user->email_verified_at ?? now(),
            'avatar_url' => $user->avatar_url ?? $providerUser->getAvatar(),
        ])->save();

        return $user;
    }

    private function createUser(string $provider, ProviderUser $providerUser, string $providerUserId, ?string $email, bool $emailIsVerified): User
    {
        $name = Str::limit(trim((string) $providerUser->getName()), 80, '');

        $locale = App::getLocale();

        $organization = Organization::create([
            ...Localization::organizationDefaults(Localization::countryForLocale($locale), $locale),
            'name' => $name,
            'pending_profile' => true,
            'owner_name' => $name,
            'email' => $email,
        ]);

        $user = $organization->users()->create([
            'name' => $name,
            'email' => $email,
            'avatar_url' => $providerUser->getAvatar(),
            'locale' => $locale,
        ]);

        if ($emailIsVerified) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        $user->socialAccounts()->create([
            'provider' => $provider,
            'provider_user_id' => $providerUserId,
            'email' => $email,
            'avatar_url' => $providerUser->getAvatar(),
        ]);

        return $user;
    }

    /**
     * Google e Apple informam `email_verified` (às vezes como texto "true"); sem a informação, não confia.
     */
    private function providerVerifiedEmail(ProviderUser $providerUser): bool
    {
        $raw = method_exists($providerUser, 'getRaw') ? $providerUser->getRaw() : [];
        $verified = $raw['email_verified'] ?? $raw['verified_email'] ?? false;

        return filter_var($verified, FILTER_VALIDATE_BOOLEAN);
    }
}
