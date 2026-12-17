<?php

use App\Rules\PhoneNumber;
use App\Support\Demo\BusinessRepository;
use App\Support\Phone;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Perfil do negócio (§7.9): os dados do cadastro que o assistente usa para se apresentar e atender.
 */
new #[Title('Perfil do negócio')] class extends Component
{
    public string $ownerName = '';

    public string $businessName = '';

    public string $activity = '';

    public string $city = '';

    /**
     * Cidades e bairros atendidos, um por etiqueta.
     *
     * @var list<string>
     */
    public array $areas = [];

    public string $newArea = '';

    public string $phone = '';

    public string $email = '';

    public string $servicesSummary = '';

    public string $legalName = '';

    public string $document = '';

    public string $instagram = '';

    public string $facebook = '';

    public string $website = '';

    public string $zipCode = '';

    public string $street = '';

    public string $addressNumber = '';

    public string $addressComplement = '';

    public string $neighborhood = '';

    public bool $shareAddress = false;

    public ?string $notice = null;

    public function mount(BusinessRepository $business): void
    {
        $profile = $business->profile();

        $this->ownerName = $profile['owner_name'];
        $this->businessName = $profile['business_name'];
        $this->activity = $profile['activity'];
        $this->city = $profile['city'];
        $this->areas = $this->splitAreas($profile['region'] ?: $profile['city']);
        $this->phone = $profile['phone'];
        $this->email = $profile['email'];
        $this->servicesSummary = $profile['services_summary'];
        $this->legalName = $profile['legal_name'];
        $this->document = $profile['document'];
        $this->instagram = $profile['instagram'];
        $this->facebook = $profile['facebook'];
        $this->website = $profile['website'];
        $this->zipCode = $profile['zip_code'];
        $this->street = $profile['street'];
        $this->addressNumber = $profile['address_number'];
        $this->addressComplement = $profile['address_complement'];
        $this->neighborhood = $profile['neighborhood'];
        $this->shareAddress = (bool) $profile['share_address'];
    }

    public function save(BusinessRepository $business): void
    {
        $this->validate(
            [
                'ownerName' => ['required', 'string', 'min:3', 'max:80'],
                'businessName' => ['required', 'string', 'min:2', 'max:80'],
                'activity' => ['required', 'string', 'min:3', 'max:60'],
                'city' => ['required', 'string', 'min:2', 'max:80'],
                'areas' => ['array', 'max:30'],
                'areas.*' => ['string', 'max:80'],
                'phone' => ['nullable', new PhoneNumber],
                'email' => ['nullable', 'email', 'max:120'],
                'servicesSummary' => ['nullable', 'string', 'max:300'],
                'legalName' => ['nullable', 'string', 'max:120'],
                'document' => ['nullable', 'regex:/^\d{2}\.\d{3}\.\d{3}\/\d{4}-\d{2}$/'],
                'instagram' => ['nullable', 'string', 'max:120'],
                'facebook' => ['nullable', 'string', 'max:160'],
                'website' => ['nullable', 'string', 'max:160'],
                'zipCode' => ['nullable', 'regex:/^\d{5}-\d{3}$/'],
                'street' => ['nullable', 'string', 'max:120'],
                'addressNumber' => ['nullable', 'string', 'max:20'],
                'addressComplement' => ['nullable', 'string', 'max:80'],
                'neighborhood' => ['nullable', 'string', 'max:80'],
                'shareAddress' => ['boolean'],
            ],
            [
                'document.regex' => __('Informe o CNPJ completo, por exemplo 12.345.678/0001-90.'),
                'zipCode.regex' => __('Informe o CEP completo, por exemplo 13010-000.'),
            ],
            [
                'ownerName' => __('seu nome'),
                'businessName' => __('nome do negócio'),
                'activity' => __('atividade'),
                'city' => __('cidade'),
                'areas' => __('lugares que você atende'),
                'phone' => 'WhatsApp',
                'email' => __('e-mail'),
                'servicesSummary' => __('resumo do que você faz'),
                'legalName' => __('razão social'),
                'document' => __('CNPJ'),
                'instagram' => 'Instagram',
                'facebook' => 'Facebook',
                'website' => __('site'),
                'zipCode' => __('CEP'),
                'street' => __('rua'),
                'addressNumber' => __('número'),
                'addressComplement' => __('complemento'),
                'neighborhood' => __('bairro'),
            ],
        );

        $ownerName = trim($this->ownerName);
        $city = trim($this->city);

        $business->update([
            'owner_name' => $ownerName,
            'owner_first_name' => str($ownerName)->before(' ')->toString(),
            'business_name' => trim($this->businessName),
            'activity' => trim($this->activity),
            'city' => $city,
            'region' => $this->areas !== [] ? $this->joinAreas($this->areas) : $city,
            'phone' => Phone::normalize($this->phone),
            'email' => mb_strtolower(trim($this->email)),
            'services_summary' => trim($this->servicesSummary),
            'legal_name' => trim($this->legalName),
            'document' => $this->document,
            'instagram' => $this->instagramHandle($this->instagram),
            'facebook' => trim($this->facebook),
            'website' => trim($this->website),
            'zip_code' => $this->zipCode,
            'street' => trim($this->street),
            'address_number' => trim($this->addressNumber),
            'address_complement' => trim($this->addressComplement),
            'neighborhood' => trim($this->neighborhood),
            'share_address' => $this->shareAddress,
        ]);

        $this->instagram = $this->instagramHandle($this->instagram);

        $this->notice = __('Pronto, perfil salvo! O assistente já usa os dados novos.');
    }

    /**
     * Inclui na lista o lugar digitado (aceita vários separados por vírgula).
     */
    public function addArea(): void
    {
        foreach ($this->splitAreas($this->newArea) as $area) {
            $alreadyListed = collect($this->areas)->contains(fn (string $listed): bool => mb_strtolower($listed) === mb_strtolower($area));

            if (! $alreadyListed) {
                $this->areas[] = str($area)->limit(80, '')->toString();
            }
        }

        $this->newArea = '';
    }

    public function removeArea(int $index): void
    {
        unset($this->areas[$index]);
        $this->areas = array_values($this->areas);
    }

    /**
     * "Campinas, Sumaré e Hortolândia" => ["Campinas", "Sumaré", "Hortolândia"].
     *
     * @return list<string>
     */
    private function splitAreas(string $text): array
    {
        return collect(preg_split('/\s*(?:,|;|\n|\s+(?:e|y)\s+)\s*/u', trim($text)) ?: [])
            ->map(fn (string $area): string => trim($area))
            ->filter()
            ->values()
            ->all();
    }

    /**
     * ["Campinas", "Sumaré", "Hortolândia"] => "Campinas, Sumaré e Hortolândia".
     *
     * @param  list<string>  $areas
     */
    private function joinAreas(array $areas): string
    {
        return collect($areas)->join(', ', ' '.__('e').' ');
    }

    /**
     * Aceita o @ ou o link do perfil e guarda sempre como "@usuario".
     */
    private function instagramHandle(string $value): string
    {
        $handle = str(trim($value))
            ->replaceMatches('#^(https?://)?(www\.)?instagram\.com/#i', '')
            ->before('?')
            ->trim('/@ ')
            ->toString();

        return $handle === '' ? '' : '@'.$handle;
    }
};
?>

<div class="mx-auto w-full max-w-2xl pb-8">
    <x-page-header :title="__('Perfil do negócio')" :subtitle="__('O assistente usa estes dados para se apresentar')" :back="route('mais')" />

    @if ($notice)
        <div class="mb-4 flex items-start gap-3 rounded-card bg-success-soft p-4 text-sm font-semibold text-ink" role="status">
            <x-icon name="check-circle" class="size-5 shrink-0 text-success" />
            <p>{{ $notice }}</p>
        </div>
    @endif

    <form wire:submit="save" class="space-y-4" novalidate>
        <x-card class="space-y-4">
            <h2 class="text-sm font-semibold tracking-wide text-muted uppercase">{{ __('Você') }}</h2>
            <x-input :label="__('Seu nome')" wire:model="ownerName" icon="user" autocomplete="name" required />
            <x-phone-input :label="__('Seu WhatsApp')" wire:model="phone" autocomplete="tel" />
            <x-input :label="__('E-mail')" type="email" wire:model="email" icon="envelope" inputmode="email" autocomplete="email" />
        </x-card>

        <x-card class="space-y-4">
            <h2 class="text-sm font-semibold tracking-wide text-muted uppercase">{{ __('Seu negócio') }}</h2>
            <x-input :label="__('Nome do negócio')" wire:model="businessName" icon="briefcase" :hint="__('É o nome que o cliente vê nas mensagens.')" required />
            <x-input :label="__('O que você faz')" wire:model="activity" icon="wrench" list="atividades" :placeholder="__('Ex.: Eletricista')" required />
            <datalist id="atividades">
                @foreach (\App\Support\Demo\BusinessRepository::ACTIVITIES as $option)
                    <option value="{{ __($option) }}"></option>
                @endforeach
            </datalist>
            <x-textarea :label="__('Resumo do seu trabalho')" wire:model="servicesSummary" rows="2" :placeholder="__('Ex.: Instalação e limpeza de ar-condicionado split.')" :hint="__('Uma frase, como você contaria para um cliente.')" />
        </x-card>

        <x-card class="space-y-4">
            <div>
                <h2 class="text-sm font-semibold tracking-wide text-muted uppercase">{{ __('Dados da empresa') }}</h2>
                <p class="mt-1 text-sm text-muted">{{ __('Só se você tiver CNPJ. Pode deixar em branco.') }}</p>
            </div>
            <x-input :label="__('Razão social')" wire:model="legalName" icon="building-office" :placeholder="__('Ex.: Maycon Silva Climatização LTDA')" :hint="__('O nome que aparece no cartão do CNPJ.')" />
            <x-input :label="__('CNPJ')" wire:model="document" icon="identification" inputmode="numeric" placeholder="12.345.678/0001-90" x-mask="99.999.999/9999-99" />
        </x-card>

        <x-card class="space-y-4">
            <div>
                <h2 class="text-sm font-semibold tracking-wide text-muted uppercase">{{ __('Redes sociais') }}</h2>
                <p class="mt-1 text-sm text-muted">{{ __('O assistente pode mandar para o cliente ver seus trabalhos.') }}</p>
            </div>
            <x-input label="Instagram" wire:model="instagram" icon="camera" :placeholder="__('@seunegocio')" autocapitalize="none" />
            <x-input label="Facebook" wire:model="facebook" icon="link" :placeholder="__('facebook.com/seunegocio')" autocapitalize="none" />
            <x-input :label="__('Site')" type="url" wire:model="website" icon="globe-alt" inputmode="url" :placeholder="__('www.seunegocio.com.br')" autocapitalize="none" />
        </x-card>

        <x-card class="space-y-4">
            <div>
                <h2 class="text-sm font-semibold tracking-wide text-muted uppercase">{{ __('Onde você atende') }}</h2>
                <p class="mt-1 text-sm text-muted">{{ __('O assistente avisa o cliente se você vai até onde ele mora.') }}</p>
            </div>
            <x-input :label="__('Sua cidade')" wire:model="city" icon="map-pin" :placeholder="__('Ex.: Campinas - SP')" required />

            <x-field :label="__('Lugares que você atende')" for="campo-new-area" :hint="__('Escreva uma cidade ou bairro e toque em Adicionar.')" :error="$errors->first('areas')">
                @if ($areas !== [])
                    <ul class="mb-3 flex flex-wrap gap-2" aria-label="{{ __('Lugares que você atende') }}">
                        @foreach ($areas as $index => $area)
                            <li wire:key="area-{{ $index }}-{{ $area }}" class="inline-flex min-h-9 items-center gap-1 rounded-full bg-brand-soft py-1 pr-1 pl-3 text-sm font-semibold text-ink">
                                {{ $area }}
                                <button type="button" wire:click="removeArea({{ $index }})" class="inline-flex size-7 items-center justify-center rounded-full text-muted hover:bg-white hover:text-danger" aria-label="{{ __('Tirar :area', ['area' => $area]) }}">
                                    <x-icon name="x" class="size-4" />
                                </button>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <p class="mb-3 rounded-control bg-background p-3 text-sm text-muted">{{ __('Nenhum lugar ainda. Se ficar vazio, o assistente diz que você atende só na sua cidade.') }}</p>
                @endif

                <div class="flex gap-2">
                    <input
                        id="campo-new-area"
                        type="text"
                        wire:model="newArea"
                        wire:keydown.enter.prevent="addArea"
                        placeholder="{{ __('Ex.: Sumaré') }}"
                        class="block min-h-11 w-full min-w-0 rounded-control border border-line bg-surface px-3.5 text-base text-ink placeholder:text-muted/80 focus:border-brand focus:ring-2 focus:ring-brand/15 focus:outline-none"
                    >
                    <x-button variant="secondary" icon="plus" wire:click="addArea">{{ __('Adicionar') }}</x-button>
                </div>
            </x-field>
        </x-card>

        <x-card class="space-y-4">
            <div>
                <h2 class="text-sm font-semibold tracking-wide text-muted uppercase">{{ __('Endereço do negócio') }}</h2>
                <p class="mt-1 text-sm text-muted">{{ __('Sua loja, oficina ou escritório. Pode deixar em branco.') }}</p>
            </div>
            <x-input :label="__('CEP')" wire:model="zipCode" icon="map-pin" inputmode="numeric" placeholder="13010-000" x-mask="99999-999" class="max-w-48" />
            <x-input :label="__('Rua')" wire:model="street" :placeholder="__('Ex.: Rua das Flores')" autocomplete="address-line1" />
            <div class="grid grid-cols-2 gap-4">
                <x-input :label="__('Número')" wire:model="addressNumber" :placeholder="__('Ex.: 120')" />
                <x-input :label="__('Complemento')" wire:model="addressComplement" :placeholder="__('Ex.: Sala 2')" />
            </div>
            <x-input :label="__('Bairro')" wire:model="neighborhood" :placeholder="__('Ex.: Centro')" />
            <x-switch :label="__('Cliente pode vir até aqui')" :description="__('Se ligar, o assistente passa o endereço quando o cliente perguntar.')" wire:model="shareAddress" />
        </x-card>

        <x-card class="flex items-start gap-3 bg-brand-soft">
            <x-icon name="sparkles" class="size-5 shrink-0 text-brand" />
            <p class="text-sm text-ink">
                {{ __('Preços, horários e regras ficam em') }}
                <a href="{{ route('conhecimento') }}" class="font-semibold text-brand underline">{{ __('Ensinar o assistente') }}</a>.
            </p>
        </x-card>

        <div class="flex flex-col gap-3 pt-2">
            <x-button type="submit" size="lg" icon="check" block wire:loading.attr="disabled" wire:target="save">
                <span wire:loading.remove wire:target="save">{{ __('Salvar perfil') }}</span>
                <span wire:loading wire:target="save">{{ __('Salvando...') }}</span>
            </x-button>
            <x-button variant="ghost" :href="route('mais')" block>{{ __('Voltar') }}</x-button>
        </div>
    </form>
</div>
