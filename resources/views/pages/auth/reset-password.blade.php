<?php

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Criar uma nova senha a partir do link enviado por e-mail. Depois leva à tela de entrada.
 */
new #[Layout('layouts::guest')] #[Title('Criar nova senha')] class extends Component
{
    #[Locked]
    public string $token = '';

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function mount(string $token): void
    {
        $this->token = $token;
        $this->email = (string) request()->query('email', '');
    }

    public function resetPassword(): void
    {
        $this->validate([
            'email' => ['required', 'email', 'max:120'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'password.confirmed' => __('As senhas não estão iguais. Digite a mesma senha nos dois campos.'),
        ], [
            'email' => __('e-mail'),
            'password' => __('senha'),
        ]);

        $status = Password::reset(
            [
                'email' => Str::lower(trim($this->email)),
                'password' => $this->password,
                'password_confirmation' => $this->password_confirmation,
                'token' => $this->token,
            ],
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                ])->save();

                event(new PasswordReset($user));
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            $this->reset('password', 'password_confirmation');

            throw ValidationException::withMessages([
                'email' => __('Este link não vale mais. Peça um novo em "Esqueci minha senha".'),
            ]);
        }

        session()->flash('status', __('Pronto! Sua senha foi trocada. Agora é só entrar.'));

        $this->redirectRoute('entrar');
    }
};
?>

<div class="flex flex-1 flex-col">
    <a href="{{ route('entrar') }}" class="-ml-2 mb-4 inline-flex min-h-11 w-fit items-center gap-2 rounded-control px-2 text-sm font-semibold text-brand hover:bg-brand-soft">
        <x-icon name="arrow-left" class="size-5" />
        {{ __('Voltar para entrar') }}
    </a>

    <div class="mb-6">
        <h1 class="text-2xl font-bold text-ink">{{ __('Crie uma nova senha') }}</h1>
        <p class="mt-1 text-muted">{{ __('Use pelo menos 8 caracteres. Misturar letras e números deixa mais segura.') }}</p>
    </div>

    <x-card class="lg:p-8">
        <form wire:submit="resetPassword" class="flex flex-col gap-4" novalidate>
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
            <x-password-input :label="__('Nova senha')" wire:model="password" autocomplete="new-password" :placeholder="__('Mínimo de 8 caracteres')" required />
            <x-password-input :label="__('Repita a nova senha')" wire:model="password_confirmation" autocomplete="new-password" :placeholder="__('Digite a mesma senha')" required />

            <p class="text-sm text-muted">
                {{ __('Link vencido?') }}
                <a href="{{ route('senha.recuperar') }}" class="font-semibold text-brand underline-offset-4 hover:underline">{{ __('Pedir um novo link') }}</a>
            </p>

            <x-button type="submit" size="lg" block wire:loading.attr="disabled" wire:target="resetPassword">
                <span wire:loading.remove wire:target="resetPassword">{{ __('Salvar nova senha') }}</span>
                <span wire:loading wire:target="resetPassword">{{ __('Salvando...') }}</span>
            </x-button>
        </form>
    </x-card>
</div>
