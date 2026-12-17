<?php

use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Recuperação de senha: envia o link para criar uma nova senha.
 * A confirmação é a mesma exista ou não a conta, para não revelar quais e-mails estão cadastrados.
 */
new #[Layout('layouts::guest')] #[Title('Recuperar senha')] class extends Component
{
    public const MAX_ATTEMPTS = 5;

    public string $email = '';

    public bool $sent = false;

    public function sendLink(): void
    {
        $this->validate([
            'email' => ['required', 'email', 'max:120'],
        ], attributes: [
            'email' => __('e-mail'),
        ]);

        $throttleKey = 'recuperar-senha:'.request()->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_ATTEMPTS)) {
            throw ValidationException::withMessages([
                'email' => __('Muitos pedidos seguidos. Espere :seconds segundos e tente de novo.', ['seconds' => RateLimiter::availableIn($throttleKey)]),
            ]);
        }

        RateLimiter::hit($throttleKey);

        Password::sendResetLink(['email' => Str::lower(trim($this->email))]);

        $this->sent = true;
    }

    public function useAnotherEmail(): void
    {
        $this->reset('email', 'sent');
    }
};
?>

<div class="flex flex-1 flex-col">
    <a href="{{ route('entrar') }}" class="-ml-2 mb-4 inline-flex min-h-11 w-fit items-center gap-2 rounded-control px-2 text-sm font-semibold text-brand hover:bg-brand-soft">
        <x-icon name="arrow-left" class="size-5" />
        {{ __('Voltar para entrar') }}
    </a>

    @if ($sent)
        <x-card class="flex flex-col items-center gap-3 py-8 text-center lg:p-8">
            <span class="grid size-14 place-items-center rounded-full bg-success-soft text-success">
                <x-icon name="envelope" class="size-7" />
            </span>
            <h1 class="text-xl font-bold text-ink">{{ __('Confira seu e-mail') }}</h1>
            <p class="max-w-sm text-sm text-muted">
                {!! __('Se existir uma conta com :email, você vai receber um link para criar uma nova senha. Ele vale por 60 minutos.', ['email' => '<strong class="font-semibold text-ink">'.e($email).'</strong>']) !!}
            </p>
            <div class="mt-2 flex w-full flex-col gap-2">
                <x-button :href="route('entrar')" size="lg" block>{{ __('Voltar para entrar') }}</x-button>
                <x-button variant="ghost" wire:click="useAnotherEmail" block>{{ __('Usar outro e-mail') }}</x-button>
            </div>
            <p class="text-xs text-muted">{{ __('Não chegou? Olhe também a caixa de spam.') }}</p>
        </x-card>
    @else
        <div class="mb-6">
            <h1 class="text-2xl font-bold text-ink">{{ __('Esqueceu a senha?') }}</h1>
            <p class="mt-1 text-muted">{{ __('Sem problema. Informe seu e-mail e enviamos um link para você criar outra.') }}</p>
        </div>

        <x-card class="lg:p-8">
            <form wire:submit="sendLink" class="flex flex-col gap-4" novalidate>
                <x-input
                    :label="__('E-mail da conta')"
                    type="email"
                    wire:model="email"
                    icon="envelope"
                    autocomplete="email"
                    inputmode="email"
                    :placeholder="__('seuemail@exemplo.com')"
                    required
                />

                <x-button type="submit" size="lg" block wire:loading.attr="disabled" wire:target="sendLink">
                    <span wire:loading.remove wire:target="sendLink">{{ __('Enviar link') }}</span>
                    <span wire:loading wire:target="sendLink">{{ __('Enviando...') }}</span>
                </x-button>
            </form>
        </x-card>
    @endif
</div>
