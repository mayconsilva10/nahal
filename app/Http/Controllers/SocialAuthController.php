<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Auth\SocialProviders;
use App\Support\Auth\SocialSignIn;
use App\Support\Auth\SocialSignInRefused;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Contracts\User as ProviderUser;
use Laravel\Socialite\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;
use Throwable;

/**
 * Entrar com Google, Facebook ou Apple: manda a pessoa ao provedor e recebe a volta.
 * O `state` do OAuth é conferido pelo Socialite na sessão; só a Apple, que volta por POST de outro site
 * (sem o cookie da sessão), usa `stateless()` com o `nonce` num cookie criptografado.
 *
 * O mesmo retorno serve para ligar uma conta a quem já entrou (tela "Como você entra"): o pedido fica na sessão
 * ou, para a Apple, num cookie criptografado de vida curta (o POST da Apple não traz o cookie da sessão).
 */
class SocialAuthController extends Controller
{
    /**
     * Sessão (Google/Facebook) com o provedor que a pessoa logada pediu para ligar.
     */
    private const LINK_SESSION_KEY = 'social_link_provider';

    /**
     * Cookie (Apple) com quem pediu para ligar: "id do usuário|provedor|expira em".
     */
    public const LINK_COOKIE = 'social_link';

    private const LINK_COOKIE_MINUTES = 10;

    public function redirect(string $provider): SymfonyRedirectResponse
    {
        abort_unless(SocialProviders::isEnabled($provider), 404);

        // Quem começa a entrar não continua um pedido de ligar conta de outra pessoa deixado neste aparelho.
        self::forgetPendingLink();

        return $this->driver($provider)->redirect();
    }

    /**
     * Descarta o pedido de ligar a Apple guardado no cookie (ao sair da conta e ao começar a entrar).
     */
    public static function forgetPendingLink(): void
    {
        Cookie::queue(Cookie::forget(self::LINK_COOKIE));
    }

    /**
     * Quem já entrou liga outra conta (Google, Facebook ou Apple).
     */
    public function connect(Request $request, string $provider): SymfonyRedirectResponse
    {
        abort_unless(SocialProviders::isEnabled($provider), 404);

        if (SocialProviders::returnsByPost($provider)) {
            $expiresAt = now()->addMinutes(self::LINK_COOKIE_MINUTES)->getTimestamp();

            Cookie::queue(Cookie::make(
                self::LINK_COOKIE,
                $request->user()->getAuthIdentifier().'|'.$provider.'|'.$expiresAt,
                self::LINK_COOKIE_MINUTES,
                null,
                null,
                true,
                true,
                false,
                'none',
            ));
        } else {
            $request->session()->put(self::LINK_SESSION_KEY, $provider);
        }

        return $this->driver($provider)->redirect();
    }

    public function callback(Request $request, string $provider, SocialSignIn $socialSignIn): RedirectResponse
    {
        abort_unless(SocialProviders::isEnabled($provider), 404);

        $linkingUser = $this->linkingUser($request, $provider);

        if ($linkingUser === null && Auth::check()) {
            return redirect()->route('inicio');
        }

        $label = SocialProviders::labelWithArticle($provider);

        if ($request->filled('error')) {
            return $linkingUser !== null
                ? $this->backToSignInMethods($request, $linkingUser, 'error', __('A conta não foi ligada. Quando quiser, é só tentar de novo.'))
                : $this->backToLogin(__('Você não terminou de entrar com :provider. Quando quiser, é só tentar de novo.', ['provider' => $label]));
        }

        try {
            $providerUser = $this->driver($provider)->user();
        } catch (Throwable $exception) {
            Log::warning('Login social falhou ao buscar o usuário do provedor.', ['provider' => $provider, 'exception' => $exception->getMessage()]);

            return $linkingUser !== null
                ? $this->backToSignInMethods($request, $linkingUser, 'error', __('Não deu certo ligar sua conta com :provider. Tente de novo.', ['provider' => $label]))
                : $this->backToLogin(__('Não deu certo entrar com :provider. Tente de novo.', ['provider' => $label]));
        }

        if ($linkingUser !== null) {
            return $this->linkAccount($request, $linkingUser, $provider, $providerUser, $socialSignIn);
        }

        try {
            $user = $socialSignIn->resolve($provider, $providerUser);
        } catch (SocialSignInRefused $refused) {
            return $this->backToLogin($refused->getMessage());
        }

        Auth::login($user, remember: true);
        $request->session()->regenerate();

        if ($user->organization?->pending_profile) {
            return redirect()->route('cadastro.completar');
        }

        return redirect()->intended(route('inicio'));
    }

    private function linkAccount(Request $request, User $user, string $provider, ProviderUser $providerUser, SocialSignIn $socialSignIn): RedirectResponse
    {
        try {
            $socialSignIn->link($user, $provider, $providerUser);
        } catch (SocialSignInRefused $refused) {
            return $this->backToSignInMethods($request, $user, 'error', $refused->getMessage());
        }

        $label = SocialProviders::labelWithArticle($provider);

        return $this->backToSignInMethods($request, $user, 'status', __('Pronto! Agora você também pode entrar com :provider.', ['provider' => $label]));
    }

    /**
     * Quem pediu para ligar uma conta, se o retorno é de um pedido de ligar (e não de entrar).
     * O pedido vale uma vez só.
     */
    private function linkingUser(Request $request, string $provider): ?User
    {
        if (SocialProviders::returnsByPost($provider)) {
            $cookie = (string) $request->cookie(self::LINK_COOKIE, '');

            if ($cookie === '') {
                return null;
            }

            self::forgetPendingLink();

            [$userId, $cookieProvider, $expiresAt] = array_pad(explode('|', $cookie), 3, null);

            if ($cookieProvider !== $provider || (int) $expiresAt < now()->getTimestamp()) {
                return null;
            }

            return User::find((int) $userId);
        }

        $requestedProvider = $request->session()->pull(self::LINK_SESSION_KEY);

        return $requestedProvider === $provider ? $request->user() : null;
    }

    /**
     * Volta à tela "Como você entra". O POST da Apple chega sem a sessão de quem pediu: a pessoa
     * (comprovada pelo cookie criptografado) entra de novo nesta sessão para não ser desconectada.
     */
    private function backToSignInMethods(Request $request, User $user, string $key, string $message): RedirectResponse
    {
        if (Auth::id() !== $user->getAuthIdentifier()) {
            Auth::login($user, remember: true);
            $request->session()->regenerate();
        }

        return redirect()->route('mais.acesso')->with($key, $message);
    }

    private function driver(string $provider): Provider
    {
        $driver = Socialite::driver($provider);

        if (SocialProviders::returnsByPost($provider)) {
            return $driver->stateless()->cookieNonce();
        }

        return $driver;
    }

    private function backToLogin(string $message): RedirectResponse
    {
        return redirect()->route('entrar')->with('error', $message);
    }
}
