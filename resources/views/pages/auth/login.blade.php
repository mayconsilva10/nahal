<?php

use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Entrar com e-mail e senha. Depois de 5 tentativas erradas no mesmo minuto, pede para esperar.
 */
new #[Layout('layouts::guest')] #[Title('Entrar')] class extends Component
{
    public const MAX_ATTEMPTS = 5;

    public string $email = '';

    public string $password = '';

    public bool $remember = true;

    public function login(): void
    {
        $this->validate([
            'email' => ['required', 'email', 'max:120'],
            'password' => ['required', 'string'],
        ], attributes: [
            'email' => __('e-mail'),
            'password' => __('senha'),
        ]);

        $throttleKey = $this->throttleKey();

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            throw ValidationException::withMessages([
                'email' => __('Muitas tentativas. Espere :seconds segundos e tente de novo.', ['seconds' => $seconds]),
            ]);
        }

        if (! Auth::attempt(['email' => mb_strtolower(trim($this->email)), 'password' => $this->password], $this->remember)) {
            RateLimiter::hit($throttleKey);
            $this->reset('password');

            throw ValidationException::withMessages([
                'email' => __('E-mail ou senha não conferem. Confira e tente de novo.'),
            ]);
        }

        RateLimiter::clear($throttleKey);
        session()->regenerate();

        $this->redirectIntended(route('inicio'));
    }

    /**
     * O atalho da conta de demonstração só aparece no ambiente local.
     */
    public function showsDemoAccount(): bool
    {
        return app()->isLocal();
    }

    public function fillDemoAccount(): void
    {
        if (! $this->showsDemoAccount()) {
            return;
        }

        $this->email = DatabaseSeeder::DEMO_EMAIL;
        $this->password = DatabaseSeeder::DEMO_PASSWORD;
        $this->resetErrorBag();
    }

    private function throttleKey(): string
    {
        return Str::transliterate(mb_strtolower(trim($this->email)).'|'.request()->ip());
    }
};
?>

<div class="flex flex-1 flex-col">
    <div class="mb-6">
        <h1 class="text-2xl font-bold text-ink">{{ __('Que bom te ver de novo') }}</h1>
        <p class="mt-1 text-muted">{{ __('Entre para ver suas conversas e serviços do dia.') }}</p>
    </div>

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

    <x-social-buttons class="mb-4" />

    <x-card class="lg:p-8">
        <form wire:submit="login" class="flex flex-col gap-4" novalidate>
            <x-input
                :label="__('E-mail')"
                type="email"
                wire:model="email"
                icon="envelope"
                autocomplete="email"
                inputmode="email"
                :placeholder="__('seuemail@exemplo.com')"
                required
            />

            <div class="flex flex-col gap-1.5">
                <x-password-input wire:model="password" autocomplete="current-password" :placeholder="__('Sua senha')" required />
                <a href="{{ route('senha.recuperar') }}" class="-my-2 self-end py-2 text-sm font-semibold text-brand underline-offset-4 hover:underline">{{ __('Esqueci minha senha') }}</a>
            </div>

            <label class="flex min-h-11 cursor-pointer items-center gap-3 text-ink">
                <input type="checkbox" wire:model="remember" class="size-5 shrink-0 rounded accent-brand">
                <span>{{ __('Continuar conectado neste aparelho') }}</span>
            </label>

            <x-button type="submit" size="lg" block wire:loading.attr="disabled" wire:target="login">
                <span wire:loading.remove wire:target="login">{{ __('Entrar') }}</span>
                <span wire:loading wire:target="login">{{ __('Entrando...') }}</span>
            </x-button>
        </form>
    </x-card>

    @if ($this->showsDemoAccount())
        <div class="mt-4 flex items-start gap-3 rounded-card bg-info-soft p-4 text-sm text-ink">
            <x-icon name="info" class="size-5 text-info" />
            <div class="flex-1">
                <p>{{ __('Ambiente de testes: há uma conta de demonstração pronta.') }}</p>
                <button type="button" wire:click="fillDemoAccount" class="mt-1 -mb-2 min-h-9 font-semibold text-info underline-offset-4 hover:underline">{{ __('Usar conta de demonstração') }}</button>
            </div>
        </div>
    @endif

    <p class="mt-auto pt-8 text-center text-sm text-muted lg:mt-8">
        {{ __('Ainda não tem conta?') }}
        <a href="{{ route('cadastro') }}" class="font-semibold text-brand underline-offset-4 hover:underline">{{ __('Criar conta') }}</a>
    </p>
</div>
