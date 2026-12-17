<?php

use App\Models\Organization;
use App\Models\User;
use App\Rules\PhoneNumber;
use App\Support\Demo\BusinessRepository;
use App\Support\Localization;
use App\Support\Onboarding;
use App\Support\Phone;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Cadastro em passos curtos: dados pessoais, senha, negócio e região (com o país).
 * O idioma vem do navegador e fica gravado no usuário. No último passo cria o usuário e a organização dele, já entra e convida para a entrevista por voz.
 */
new #[Layout('layouts::guest', ['logo' => false])] #[Title('Criar conta')] class extends Component
{
    public const OTHER_ACTIVITY = 'outra';

    public const FINISHED_STEP = 5;

    /**
     * Contas novas por endereço de internet a cada hora (evita cadastro em massa por robôs).
     */
    public const MAX_ACCOUNTS_PER_HOUR = 5;

    public int $step = 1;

    public string $name = '';

    public string $phone = '';

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    public string $businessName = '';

    public string $activity = '';

    public string $otherActivity = '';

    public string $city = '';

    public string $region = '';

    public string $country = '';

    /**
     * Idioma detectado pelo navegador ao abrir o cadastro; vira o idioma da interface e do assistente.
     */
    #[Locked]
    public string $locale = '';

    /**
     * Já deixa o país marcado quando o idioma do navegador só é falado em um dos países atendidos.
     */
    public function mount(): void
    {
        $this->locale = app()->getLocale();
        $this->country = Localization::preselectedCountry($this->locale) ?? '';
    }

    /**
     * @return array<int, string>
     */
    #[Computed]
    public function steps(): array
    {
        return Onboarding::registrationSteps();
    }

    /**
     * @return array<string, string>
     */
    #[Computed]
    public function activityOptions(): array
    {
        $activities = array_map(fn (string $activity): string => __($activity), BusinessRepository::ACTIVITIES);

        return array_combine($activities, $activities) + [self::OTHER_ACTIVITY => __('Outra atividade')];
    }

    /**
     * Valida o passo atual e avança; no último passo cria a conta.
     */
    public function nextStep(BusinessRepository $business): void
    {
        if ($this->step === 1) {
            $this->email = Str::lower(trim($this->email));
        }

        $this->validate($this->rulesForStep($this->step), $this->messages(), $this->attributeNames());

        if ($this->step < count($this->steps)) {
            $this->step++;

            return;
        }

        $this->validateAllSteps();
        $this->ensureNotCreatingTooManyAccounts();

        $profile = $this->businessProfile();
        $user = $this->createAccount($profile);

        Auth::login($user, remember: true);
        session()->regenerate();

        // Enquanto não houver WhatsApp conectado, as telas mostram a demonstração com os dados do próprio cadastro.
        $business->update($profile + ['owner_first_name' => $this->firstName]);

        $this->reset('password', 'password_confirmation');
        $this->step = self::FINISHED_STEP;
    }

    private function ensureNotCreatingTooManyAccounts(): void
    {
        $throttleKey = 'cadastro|'.request()->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_ACCOUNTS_PER_HOUR)) {
            $minutes = (int) ceil(RateLimiter::availableIn($throttleKey) / 60);

            throw ValidationException::withMessages([
                'city' => __('Muitas contas criadas daqui em pouco tempo. Espere :minutes minutos e tente de novo.', ['minutes' => $minutes]),
            ]);
        }

        RateLimiter::hit($throttleKey, 3600);
    }

    /**
     * Confere de novo todos os passos antes de criar a conta (o e-mail pode ter sido usado por outra pessoa
     * enquanto o cadastro era preenchido) e volta ao primeiro passo que tiver algo errado.
     */
    private function validateAllSteps(): void
    {
        foreach (array_keys($this->steps) as $step) {
            try {
                $this->validate($this->rulesForStep($step), $this->messages(), $this->attributeNames());
            } catch (ValidationException $exception) {
                $this->step = $step;

                throw $exception;
            }
        }
    }

    /**
     * @return array{owner_name: string, phone: string, email: string, business_name: string, activity: string, city: string, region: string}
     */
    private function businessProfile(): array
    {
        $city = trim($this->city);

        return [
            'owner_name' => trim($this->name),
            'phone' => Phone::normalize($this->phone, $this->country),
            'email' => $this->email,
            'business_name' => trim($this->businessName),
            'activity' => trim($this->activity === self::OTHER_ACTIVITY ? $this->otherActivity : $this->activity),
            'city' => $city,
            'region' => filled($this->region) ? trim($this->region) : $city,
        ];
    }

    /**
     * Cria a organização (perfil do negócio) e o usuário dono dela, juntos.
     *
     * @param  array{owner_name: string, phone: string, email: string, business_name: string, activity: string, city: string, region: string}  $profile
     */
    private function createAccount(array $profile): User
    {
        return DB::transaction(function () use ($profile): User {
            $organization = Organization::create([
                ...Localization::organizationDefaults($this->country, $this->locale),
                'name' => $profile['business_name'],
                'owner_name' => $profile['owner_name'],
                'activity' => $profile['activity'],
                'city' => $profile['city'],
                'region' => $profile['region'],
                'phone' => $profile['phone'],
                'email' => $profile['email'],
            ]);

            return $organization->users()->create([
                'name' => $profile['owner_name'],
                'email' => $profile['email'],
                'password' => $this->password,
                'locale' => Localization::isSupportedLocale($this->locale) ? $this->locale : Localization::defaultLocale(),
                ...User::termsAcceptance(),
            ]);
        });
    }

    public function previousStep(): void
    {
        $this->resetValidation();
        $this->step = max(1, $this->step - 1);
    }

    #[Computed]
    public function firstName(): string
    {
        return str(trim($this->name))->before(' ')->toString();
    }

    /**
     * O WhatsApp vem antes do país: sem país escolhido, aceita o formato de qualquer país atendido; ao criar a conta,
     * a nova conferência usa o país escolhido e volta a este passo se o número não for desse país.
     *
     * @return array<string, list<mixed>>
     */
    private function rulesForStep(int $step): array
    {
        return match ($step) {
            1 => [
                'name' => ['required', 'string', 'min:3', 'max:80'],
                'phone' => ['required', filled($this->country) ? new PhoneNumber($this->country) : new PhoneNumber(anyCountry: true)],
                'email' => ['required', 'email', 'max:120', 'unique:users,email'],
            ],
            2 => [
                'password' => ['required', 'string', 'min:8', 'confirmed'],
            ],
            3 => [
                'businessName' => ['required', 'string', 'min:2', 'max:80'],
                'activity' => ['required', 'in:'.implode(',', array_keys($this->activityOptions))],
                'otherActivity' => $this->activity === self::OTHER_ACTIVITY ? ['required', 'string', 'min:3', 'max:60'] : ['nullable'],
            ],
            4 => [
                'country' => ['required', 'in:'.implode(',', array_keys(Localization::countries()))],
                'city' => ['required', 'string', 'min:2', 'max:80'],
                'region' => ['nullable', 'string', 'max:160'],
            ],
            default => [],
        };
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'email.unique' => __('Já existe uma conta com este e-mail. Toque em "Entrar" para usar essa conta.'),
            'password.confirmed' => __('As senhas não estão iguais. Digite a mesma senha nos dois campos.'),
            'activity.required' => __('Escolha a atividade que mais combina com o seu trabalho.'),
            'otherActivity.required' => __('Conte em poucas palavras qual é a sua atividade.'),
            'country.required' => __('Escolha o país onde você trabalha.'),
            'country.in' => __('Escolha o país onde você trabalha.'),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function attributeNames(): array
    {
        return [
            'name' => __('nome'),
            'phone' => 'WhatsApp',
            'email' => __('e-mail'),
            'password' => __('senha'),
            'businessName' => __('nome do negócio'),
            'activity' => __('atividade'),
            'otherActivity' => __('atividade'),
            'city' => __('cidade'),
            'region' => __('região de atendimento'),
        ];
    }
};
?>

<div class="flex flex-1 flex-col">
    @if ($step === $this::FINISHED_STEP)
        {{-- Conta criada: convite para a entrevista --}}
        <div class="flex flex-1 flex-col items-center justify-center gap-4 text-center lg:flex-none">
            <span class="grid size-16 place-items-center rounded-full bg-success-soft text-success">
                <x-icon name="check-circle" class="size-9" />
            </span>
            <h1 class="text-2xl font-bold text-ink">{{ __('Tudo pronto, :name!', ['name' => $this->firstName]) }}</h1>
            <p class="max-w-sm text-muted">
                {{ __('Sua conta foi criada. Agora vou conhecer um pouco sobre seu negócio para aprender como você trabalha e ajudar a atender seus clientes.') }}
            </p>

            <x-card class="mt-2 flex w-full items-center gap-3 text-left">
                <span class="grid size-11 shrink-0 place-items-center rounded-full bg-brand text-white">
                    <x-icon name="microphone" class="size-5" />
                </span>
                <div class="text-sm">
                    <p class="font-semibold text-ink">{{ __('Entrevista rápida, por áudio ou texto') }}</p>
                    <p class="text-muted">{{ __('Leva uns 5 minutos. Dá para pausar e continuar depois.') }}</p>
                </div>
            </x-card>
        </div>

        <div class="mt-8 flex flex-col gap-3">
            <x-button :href="route('entrevista')" size="lg" icon="microphone" block>{{ __('Começar entrevista') }}</x-button>
            <x-button :href="route('inicio')" variant="ghost" block>{{ __('Fazer depois') }}</x-button>
        </div>
    @else
        {{-- Progresso --}}
        <div class="mb-6 flex items-center gap-2">
            @if ($step > 1)
                <button type="button" wire:click="previousStep" class="-ml-2 grid size-11 shrink-0 place-items-center rounded-full text-brand hover:bg-brand-soft" aria-label="{{ __('Voltar ao passo anterior') }}">
                    <x-icon name="arrow-left" />
                </button>
            @else
                <a href="{{ route('boas-vindas') }}" class="-ml-2 grid size-11 shrink-0 place-items-center rounded-full text-brand hover:bg-brand-soft" aria-label="{{ __('Voltar para as boas-vindas') }}">
                    <x-icon name="arrow-left" />
                </a>
            @endif

            <div class="flex flex-1 gap-1.5" role="progressbar" aria-label="{{ __('Progresso do cadastro') }}" aria-valuemin="1" aria-valuemax="{{ count($this->steps) }}" aria-valuenow="{{ $step }}" aria-valuetext="{{ __('Passo :step de :total', ['step' => $step, 'total' => count($this->steps)]) }}">
                @foreach ($this->steps as $number => $stepTitle)
                    <span @class(['h-1.5 flex-1 rounded-full transition-colors', 'bg-brand' => $number <= $step, 'bg-line' => $number > $step])></span>
                @endforeach
            </div>

            <a href="{{ route('boas-vindas') }}" class="-mr-2 grid size-11 shrink-0 place-items-center rounded-full text-brand hover:bg-brand-soft" aria-label="{{ __('Sair do cadastro') }}">
                <x-icon name="x" />
            </a>
        </div>

        <p class="text-sm font-semibold text-muted">{{ __('Passo :step de :total', ['step' => $step, 'total' => count($this->steps)]) }} · {{ $this->steps[$step] }}</p>

        <form wire:submit="nextStep" class="mt-2 flex flex-1 flex-col lg:flex-none" novalidate wire:key="passo-{{ $step }}">
            @switch($step)
                @case(1)
                    <h1 class="text-2xl font-bold text-ink">{{ __('Como podemos te chamar?') }}</h1>
                    <p class="mt-1 text-muted">{{ __('Usamos esses dados para criar sua conta.') }}</p>

                    <x-social-buttons class="mt-6" :divider="__('ou preencha seus dados')" />

                    <div class="mt-6 flex flex-col gap-4">
                        <x-input :label="__('Seu nome')" wire:model="name" icon="user" autocomplete="name" :placeholder="__('Ex.: Maycon Oliveira')" required />
                        <x-phone-input
                            label="WhatsApp"
                            wire:model="phone"
                            country-model="country"
                            autocomplete="tel-national"
                            :hint="__('O número que seus clientes já usam para falar com você.')"
                            required
                        />
                        <x-input :label="__('E-mail')" type="email" wire:model="email" icon="envelope" autocomplete="email" inputmode="email" :placeholder="__('seuemail@exemplo.com')" required />
                    </div>
                    @break

                @case(2)
                    <h1 class="text-2xl font-bold text-ink">{{ __('Crie uma senha') }}</h1>
                    <p class="mt-1 text-muted">{{ __('Use pelo menos 8 caracteres. Misturar letras e números deixa mais segura.') }}</p>

                    <div class="mt-6 flex flex-col gap-4">
                        <x-password-input wire:model="password" autocomplete="new-password" :placeholder="__('Mínimo de 8 caracteres')" required />
                        <x-password-input :label="__('Repita a senha')" wire:model="password_confirmation" autocomplete="new-password" :placeholder="__('Digite a mesma senha')" required />
                    </div>
                    @break

                @case(3)
                    <h1 class="text-2xl font-bold text-ink">{{ __('Sobre o seu negócio') }}</h1>
                    <p class="mt-1 text-muted">{{ __('É assim que seus clientes vão ver você.') }}</p>

                    <div class="mt-6 flex flex-col gap-4">
                        <x-input :label="__('Nome do negócio')" wire:model="businessName" icon="briefcase" :placeholder="__('Ex.: Maycon Climatização')" :hint="__('Pode ser o seu próprio nome.')" required />
                        <x-select :label="__('O que você faz?')" wire:model.live="activity" icon="wrench" :options="$this->activityOptions" :placeholder="__('Escolha sua atividade')" required />
                        @if ($activity === $this::OTHER_ACTIVITY)
                            <x-input :label="__('Qual é a sua atividade?')" wire:model="otherActivity" :placeholder="__('Ex.: Instalador de câmeras')" required />
                        @endif
                    </div>
                    @break

                @case(4)
                    <h1 class="text-2xl font-bold text-ink">{{ __('Onde você atende?') }}</h1>
                    <p class="mt-1 text-muted">{{ __('Assim o assistente sabe responder quando perguntarem se você vai até o cliente.') }}</p>

                    <div class="mt-6 flex flex-col gap-4">
                        <x-country-picker wire:model="country" />
                        <x-input :label="__('Cidade')" wire:model="city" icon="map-pin" autocomplete="address-level2" :placeholder="__('Ex.: Campinas - SP')" required />
                        <x-textarea :label="__('Bairros ou cidades próximas')" wire:model="region" rows="3" :placeholder="__('Ex.: Campinas, Sumaré, Hortolândia e Valinhos')" :hint="__('Opcional. Você pode mudar depois.')" />
                    </div>
                    @break
            @endswitch

            <div class="mt-auto flex flex-col gap-3 pt-8 lg:mt-0">
                <x-button type="submit" size="lg" block :icon-right="$step < count($this->steps) ? 'arrow-right' : null" wire:loading.attr="disabled" wire:target="nextStep">
                    <span wire:loading.remove wire:target="nextStep">{{ $step < count($this->steps) ? __('Continuar') : __('Criar conta') }}</span>
                    <span wire:loading wire:target="nextStep">{{ $step < count($this->steps) ? __('Conferindo...') : __('Criando sua conta...') }}</span>
                </x-button>

                @if ($step === 1)
                    <p class="text-center text-sm text-muted">
                        {{ __('Já tem conta?') }}
                        <a href="{{ route('entrar') }}" class="font-semibold text-brand underline-offset-4 hover:underline">{{ __('Entrar') }}</a>
                    </p>
                @elseif ($step === count($this->steps))
                    @include('partials.terms-consent', ['message' => 'Ao criar a conta, você concorda com os :terms e a :privacy.'])
                @endif
            </div>
        </form>
    @endif
</div>
