<?php

use App\Models\SocialAccount;
use App\Models\User;
use App\Support\Auth\SocialProviders;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Como você entra: contas do Google, Facebook e Apple ligadas (ligar outra, desligar) e criar ou trocar a senha.
 * Nunca deixa a pessoa sem nenhum jeito de entrar.
 */
new #[Title('Como você entra')] class extends Component
{
    /**
     * Tentativas com a senha de hoje errada, por minuto, antes de pedir para esperar.
     */
    public const MAX_PASSWORD_ATTEMPTS = 5;

    public string $current_password = '';

    public string $password = '';

    public string $password_confirmation = '';

    #[Computed]
    public function user(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }

    /**
     * @return Collection<string, SocialAccount>
     */
    #[Computed]
    public function accounts(): Collection
    {
        return $this->user->socialAccounts()->get()->keyBy('provider');
    }

    /**
     * Provedores para mostrar, na ordem dos botões: os que podem ser ligados e os já ligados.
     *
     * @return list<string>
     */
    #[Computed]
    public function providers(): array
    {
        return array_values(array_filter(
            SocialProviders::supported(),
            fn (string $provider): bool => SocialProviders::isEnabled($provider) || $this->accounts->has($provider),
        ));
    }

    #[Computed]
    public function canDisconnect(): bool
    {
        return $this->user->canDisconnectSocialAccount();
    }

    #[Computed]
    public function hasPassword(): bool
    {
        return filled($this->user->getAuthPassword());
    }

    public function disconnect(string $provider): void
    {
        $account = $this->accounts->get($provider);

        if ($account === null) {
            return;
        }

        if (! $this->canDisconnect) {
            session()->flash('error', __('Este é o único jeito de entrar na sua conta. Crie uma senha antes de desligar.'));
            $this->redirectRoute('mais.acesso');

            return;
        }

        $account->delete();

        session()->flash('status', __('Pronto! Você não entra mais com :provider.', ['provider' => SocialProviders::labelWithArticle($provider)]));
        $this->redirectRoute('mais.acesso');
    }

    public function savePassword(): void
    {
        if (blank($this->user->email)) {
            return;
        }

        $hadPassword = $this->hasPassword;

        $this->validate([
            'current_password' => $hadPassword ? ['required', 'string'] : ['nullable'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'current_password.required' => __('Digite a senha que você usa hoje.'),
            'password.confirmed' => __('As senhas não estão iguais. Digite a mesma senha nos dois campos.'),
        ], [
            'password' => __('nova senha'),
        ]);

        if ($hadPassword) {
            $this->ensureCurrentPasswordIsCorrect();
        }

        // Novo "lembrar de mim": aparelhos que entraram com a senha antiga saem da conta (middleware auth.session);
        // este aparelho continua dentro, com sessão nova.
        $this->user->forceFill([
            'password' => $this->password,
            'remember_token' => Str::random(60),
        ])->save();

        Auth::login($this->user, remember: true);
        session()->regenerate();

        $this->reset('current_password', 'password', 'password_confirmation');

        session()->flash('status', $hadPassword
            ? __('Pronto! Sua senha foi trocada.')
            : __('Pronto! Agora você também pode entrar com seu e-mail e senha.'));
        $this->redirectRoute('mais.acesso');
    }

    /**
     * Confere a senha de hoje, com limite de tentativas por pessoa.
     */
    private function ensureCurrentPasswordIsCorrect(): void
    {
        $throttleKey = 'trocar-senha|'.$this->user->getAuthIdentifier();

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_PASSWORD_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            throw ValidationException::withMessages([
                'current_password' => __('Muitas tentativas. Espere :seconds segundos e tente de novo.', ['seconds' => $seconds]),
            ]);
        }

        if (! Hash::check($this->current_password, (string) $this->user->getAuthPassword())) {
            RateLimiter::hit($throttleKey);
            $this->reset('current_password');

            throw ValidationException::withMessages([
                'current_password' => __('Esta não é a senha que você usa hoje. Confira e tente de novo.'),
            ]);
        }

        RateLimiter::clear($throttleKey);
    }
};
?>

<div class="mx-auto w-full max-w-2xl pb-8">
    <x-page-header :title="__('Como você entra')" :back="route('mais')" />

    @if (session('status'))
        <div class="mb-4 flex items-start gap-3 rounded-card bg-success-soft p-4 text-sm font-semibold text-ink" role="status">
            <x-icon name="check-circle" class="size-5 shrink-0 text-success" />
            <p>{{ session('status') }}</p>
        </div>
    @endif

    @if (session('error'))
        <div class="mb-4 flex items-start gap-3 rounded-card bg-danger-soft p-4 text-sm font-semibold text-ink" role="alert">
            <x-icon name="alert" class="size-5 shrink-0 text-danger" />
            <p>{{ session('error') }}</p>
        </div>
    @endif

    @if ($this->providers !== [])
        <section aria-labelledby="contas-ligadas">
            <h2 id="contas-ligadas" class="mb-2 text-sm font-semibold text-muted">{{ __('Entrar com outra conta') }}</h2>
            <x-card :padding="false" class="divide-y divide-line">
                @foreach ($this->providers as $provider)
                    @php($account = $this->accounts->get($provider))
                    <div class="flex min-h-16 flex-wrap items-center gap-3 px-4 py-3" data-provider="{{ $provider }}">
                        <x-social-logo :provider="$provider" />
                        <div class="min-w-0 flex-1">
                            <p class="truncate font-semibold text-ink">{{ \App\Support\Auth\SocialProviders::label($provider) }}</p>
                            <p class="truncate text-sm text-muted">
                                @if ($account)
                                    {{ $account->email ? __('Ligado: :email', ['email' => $account->email]) : __('Ligado') }}
                                @else
                                    {{ __('Não ligado') }}
                                @endif
                            </p>
                        </div>
                        @if ($account)
                            <x-button variant="secondary" size="sm" x-on:click="$dispatch('open-modal', 'desligar-{{ $provider }}')">{{ __('Desligar') }}</x-button>
                        @elseif (\App\Support\Auth\SocialProviders::isEnabled($provider))
                            <x-button :href="route('mais.acesso.ligar', $provider)" size="sm">{{ __('Ligar') }}</x-button>
                        @endif
                    </div>
                @endforeach
            </x-card>
        </section>
    @endif

    <section class="mt-6" aria-labelledby="sua-senha">
        <h2 id="sua-senha" class="mb-2 text-sm font-semibold text-muted">{{ __('Sua senha') }}</h2>
        <x-card>
            @if (blank($this->user->email))
                <p class="text-sm text-ink">{{ __('Para entrar com senha, sua conta precisa de um e-mail. Fale com o suporte em "Ajuda e suporte".') }}</p>
            @else
                <p class="mb-4 text-sm text-ink">
                    @if ($this->hasPassword)
                        {!! __('Você entra com o e-mail :email e sua senha. Quer trocar a senha?', ['email' => '<strong>'.e($this->user->email).'</strong>']) !!}
                    @else
                        {!! __('Você ainda não tem senha. Crie uma para entrar também com o e-mail :email.', ['email' => '<strong>'.e($this->user->email).'</strong>']) !!}
                    @endif
                </p>

                <form wire:submit="savePassword" class="flex flex-col gap-4" novalidate>
                    @if ($this->hasPassword)
                        <x-password-input :label="__('Senha de hoje')" wire:model="current_password" autocomplete="current-password" required />
                    @endif
                    <x-password-input :label="__('Nova senha')" wire:model="password" autocomplete="new-password" :placeholder="__('Mínimo de 8 caracteres')" required />
                    <x-password-input :label="__('Repita a nova senha')" wire:model="password_confirmation" autocomplete="new-password" :placeholder="__('Digite a mesma senha')" required />

                    <x-button type="submit" block wire:loading.attr="disabled" wire:target="savePassword">
                        <span wire:loading.remove wire:target="savePassword">{{ $this->hasPassword ? __('Trocar senha') : __('Criar senha') }}</span>
                        <span wire:loading wire:target="savePassword">{{ __('Salvando...') }}</span>
                    </x-button>
                </form>
            @endif
        </x-card>
    </section>

    @foreach ($this->accounts as $provider => $account)
        @if ($this->canDisconnect)
            <x-modal
                :name="'desligar-'.$provider"
                :title="__('Desligar :provider?', ['provider' => \App\Support\Auth\SocialProviders::label($provider)])"
                :description="__('Você não vai mais entrar com :provider. Seus dados continuam guardados.', ['provider' => \App\Support\Auth\SocialProviders::labelWithArticle($provider)])"
                variant="danger"
                icon="logout"
            >
                <x-slot:confirm>
                    <x-button variant="danger" x-on:click="open = false" wire:click="disconnect('{{ $provider }}')">{{ __('Desligar') }}</x-button>
                </x-slot:confirm>
            </x-modal>
        @else
            <x-modal
                :name="'desligar-'.$provider"
                :title="__('Não dá para desligar agora')"
                :description="__('Este é o único jeito de entrar na sua conta. Crie uma senha aqui embaixo e depois desligue.')"
                :cancel-label="__('Entendi')"
                icon="lock"
            >
                <x-slot:confirm></x-slot:confirm>
            </x-modal>
        @endif
    @endforeach
</div>
