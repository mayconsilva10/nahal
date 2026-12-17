<?php

use App\Models\Organization;
use App\Models\User;
use App\Rules\PhoneNumber;
use App\Support\Auth\SignsOut;
use App\Support\Demo\BusinessRepository;
use App\Support\Localization;
use App\Support\Phone;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Quem entrou pelo Google, Facebook ou Apple conta sobre o negócio numa tela só: nome, atividade, país, cidade e WhatsApp.
 * Se o provedor não mandou o nome (Apple depois do 1º login) ou o e-mail (Facebook), a tela também pergunta.
 * Até terminar, as áreas internas mandam para cá.
 */
new #[Layout('layouts::guest')] #[Title('Complete seu cadastro')] class extends Component
{
    use SignsOut;

    public const OTHER_ACTIVITY = 'outra';

    public bool $finished = false;

    #[Locked]
    public bool $asksName = false;

    #[Locked]
    public bool $asksEmail = false;

    public string $ownerName = '';

    public string $email = '';

    public string $businessName = '';

    public string $activity = '';

    public string $otherActivity = '';

    public string $city = '';

    public string $phone = '';

    public string $country = '';

    public function mount(): void
    {
        $organization = $this->organization();

        if (! $organization->pending_profile) {
            $this->redirectRoute('inicio');

            return;
        }

        $this->businessName = (string) $organization->name;
        $this->country = Localization::preselectedCountry(app()->getLocale()) ?? '';
        $this->asksName = blank(Auth::user()->name);
        $this->asksEmail = blank(Auth::user()->email);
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

    #[Computed]
    public function firstName(): string
    {
        return str((string) Auth::user()?->name)->trim()->before(' ')->toString();
    }

    public function save(BusinessRepository $business): void
    {
        // Compara e grava o e-mail sempre em minúsculas, como no cadastro e no login (evita conta repetida).
        $this->email = Str::lower(trim($this->email));

        $this->validate([
            'ownerName' => $this->asksName ? ['required', 'string', 'min:2', 'max:80'] : ['nullable'],
            'email' => $this->asksEmail ? ['required', 'email', 'max:255', Rule::unique('users', 'email')] : ['nullable'],
            'businessName' => ['required', 'string', 'min:2', 'max:80'],
            'activity' => ['required', 'in:'.implode(',', array_keys($this->activityOptions))],
            'otherActivity' => $this->activity === self::OTHER_ACTIVITY ? ['required', 'string', 'min:3', 'max:60'] : ['nullable'],
            'country' => ['required', 'in:'.implode(',', array_keys(Localization::countries()))],
            'city' => ['required', 'string', 'min:2', 'max:80'],
            'phone' => ['required', filled($this->country) ? new PhoneNumber($this->country) : new PhoneNumber(anyCountry: true)],
        ], [
            'activity.required' => __('Escolha a atividade que mais combina com o seu trabalho.'),
            'otherActivity.required' => __('Conte em poucas palavras qual é a sua atividade.'),
            'email.unique' => __('Já existe uma conta com este e-mail. Saia e entre com seu e-mail e senha.'),
            'country.required' => __('Escolha o país onde você trabalha.'),
            'country.in' => __('Escolha o país onde você trabalha.'),
        ], [
            'ownerName' => __('seu nome'),
            'email' => __('e-mail'),
            'businessName' => __('nome do negócio'),
            'activity' => __('atividade'),
            'otherActivity' => __('atividade'),
            'city' => __('cidade'),
            'phone' => 'WhatsApp',
        ]);

        $user = Auth::user();

        $user->update(array_filter([
            'name' => $this->asksName ? trim($this->ownerName) : null,
            'email' => $this->asksEmail ? Str::lower(trim($this->email)) : null,
        ]) + User::termsAcceptance());

        $this->phone = Phone::normalize($this->phone, $this->country);
        $organization = $this->organization();
        $city = trim($this->city);
        $activity = trim($this->activity === self::OTHER_ACTIVITY ? $this->otherActivity : $this->activity);

        $organization->update([
            ...Localization::organizationDefaults($this->country, (string) $user->locale),
            'name' => trim($this->businessName),
            'activity' => $activity,
            'city' => $city,
            'region' => $city,
            'phone' => $this->phone,
            'owner_name' => $user->name,
            'email' => $organization->email ?: $user->email,
            'pending_profile' => false,
        ]);

        // Enquanto não houver WhatsApp conectado, as telas mostram a demonstração com os dados do próprio cadastro.
        $business->update([
            'owner_name' => (string) $organization->owner_name,
            'owner_first_name' => $this->firstName,
            'email' => (string) $organization->email,
            'business_name' => $organization->name,
            'activity' => $activity,
            'city' => $city,
            'region' => $city,
            'phone' => $this->phone,
        ]);

        $this->finished = true;
    }

    private function organization(): Organization
    {
        return Auth::user()->organization;
    }
};
?>

<div class="flex flex-1 flex-col">
    @if ($finished)
        <div class="flex flex-1 flex-col items-center justify-center gap-4 text-center lg:flex-none">
            <span class="grid size-16 place-items-center rounded-full bg-success-soft text-success">
                <x-icon name="check-circle" class="size-9" />
            </span>
            <h1 class="text-2xl font-bold text-ink">{{ filled($this->firstName) ? __('Tudo pronto, :name!', ['name' => $this->firstName]) : __('Tudo pronto!') }}</h1>
            <p class="max-w-sm text-muted">
                {{ __('Agora vou conhecer um pouco sobre seu negócio para aprender como você trabalha e ajudar a atender seus clientes.') }}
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
        <div class="mb-6">
            <h1 class="text-2xl font-bold text-ink">{{ filled($this->firstName) ? __('Falta pouco, :name!', ['name' => $this->firstName]) : __('Falta pouco!') }}</h1>
            <p class="mt-1 text-muted">{{ __('Conte sobre o seu negócio. É assim que seus clientes vão ver você.') }}</p>
        </div>

        <form wire:submit="save" class="flex flex-1 flex-col lg:flex-none" novalidate>
            <x-card class="flex flex-col gap-4 lg:p-8">
                @if ($asksName)
                    <x-input :label="__('Seu nome')" wire:model="ownerName" icon="user" autocomplete="name" :placeholder="__('Ex.: Maycon Silva')" required />
                @endif
                @if ($asksEmail)
                    <x-input :label="__('Seu e-mail')" type="email" wire:model="email" icon="envelope" autocomplete="email" inputmode="email" :placeholder="__('voce@exemplo.com')" :hint="__('Para avisos importantes da sua conta.')" required />
                @endif
                <x-input :label="__('Nome do negócio')" wire:model="businessName" icon="briefcase" :placeholder="__('Ex.: Maycon Climatização')" :hint="__('Pode ser o seu próprio nome.')" required />
                <x-select :label="__('O que você faz?')" wire:model.live="activity" icon="wrench" :options="$this->activityOptions" :placeholder="__('Escolha sua atividade')" required />
                @if ($activity === $this::OTHER_ACTIVITY)
                    <x-input :label="__('Qual é a sua atividade?')" wire:model="otherActivity" :placeholder="__('Ex.: Instalador de câmeras')" required />
                @endif
                <x-country-picker wire:model="country" />
                <x-input :label="__('Cidade onde você atende')" wire:model="city" icon="map-pin" autocomplete="address-level2" :placeholder="__('Ex.: Campinas - SP')" required />
                <x-phone-input
                    label="WhatsApp"
                    wire:model="phone"
                    country-model="country"
                    autocomplete="tel-national"
                    :hint="__('O número que seus clientes já usam para falar com você.')"
                    required
                />
            </x-card>

            <div class="mt-auto flex flex-col gap-3 pt-8 lg:mt-0">
                <x-button type="submit" size="lg" block wire:loading.attr="disabled" wire:target="save">
                    <span wire:loading.remove wire:target="save">{{ __('Concluir cadastro') }}</span>
                    <span wire:loading wire:target="save">{{ __('Salvando...') }}</span>
                </x-button>
                <x-button variant="ghost" wire:click="signOut" block>{{ __('Sair e voltar depois') }}</x-button>
                @include('partials.terms-consent', ['message' => 'Ao concluir, você concorda com os :terms e a :privacy.'])
            </div>
        </form>
    @endif
</div>
