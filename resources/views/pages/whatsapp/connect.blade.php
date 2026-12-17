<?php

use App\Models\WhatsAppAccount;
use App\Support\Demo\BusinessRepository;
use App\Support\WhatsApp\AccountConnector;
use App\Support\WhatsApp\WhatsAppRequestFailed;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Conexão do WhatsApp: onde tudo começa. O prestador entra com o Facebook (Embedded Signup da Meta), escolhe a conta
 * empresarial e confirma o número; a partir daí as conversas chegam em Mensagens.
 *
 * Quem já atende pelo aplicativo WhatsApp Business pode conectar o mesmo número sem tirá-lo do celular (coexistência).
 * Os dados da Cloud API digitados (Phone Number ID, WABA ID e token) só aparecem com WHATSAPP_MANUAL_CONNECTION
 * ligado, para suporte e testes: o prestador nunca vê esse formulário. A tela também mostra, depois de conectado, a situação do número
 * com as opções de conferir e desconectar.
 */
new #[Title('Conectar WhatsApp')] class extends Component
{
    public string $phoneNumberId = '';

    public string $businessAccountId = '';

    public string $accessToken = '';

    public ?string $notice = null;

    public ?string $failure = null;

    /**
     * @var list<string>
     */
    public array $warnings = [];

    public function mount(): void
    {
        $this->notice = session('whatsapp_notice');
        $this->warnings = session('whatsapp_warnings', []);
    }

    #[Computed]
    public function account(): ?WhatsAppAccount
    {
        return app(AccountConnector::class)->currentAccount();
    }

    /**
     * O botão "Conectar com o Facebook" só funciona com o aplicativo da Meta configurado no .env.
     */
    #[Computed]
    public function embeddedSignupReady(): bool
    {
        return filled(config('services.whatsapp.app_id'))
            && filled(config('services.whatsapp.app_secret'))
            && filled(config('services.whatsapp.config_id'));
    }

    /**
     * Formulário técnico (dados da Cloud API): desligado para o prestador, só para suporte e testes.
     */
    #[Computed]
    public function manualConnectionAllowed(): bool
    {
        return (bool) config('services.whatsapp.manual_connection');
    }

    /**
     * Recebe do navegador o código e os identificadores devolvidos pela janela da Meta. $fromBusinessApp indica que
     * o prestador conectou o número que já usa no aplicativo WhatsApp Business.
     */
    public function finishEmbeddedSignup(string $code, string $phoneNumberId, string $businessAccountId, bool $fromBusinessApp = false): void
    {
        $this->failure = null;

        if (! $this->embeddedSignupReady || $code === '' || ! ctype_digit($phoneNumberId) || ! ctype_digit($businessAccountId)) {
            $this->failure = __('A Meta não devolveu os dados do número. Tente conectar de novo.');

            return;
        }

        $connector = app(AccountConnector::class);

        try {
            $result = $connector->connectFromEmbeddedSignup(
                $connector->organizationForNewConnection(app(BusinessRepository::class)),
                $code,
                $phoneNumberId,
                $businessAccountId,
                $fromBusinessApp,
            );
        } catch (WhatsAppRequestFailed $exception) {
            report($exception);
            $this->failure = __('Não foi possível concluir a conexão com a Meta. Tente de novo em alguns instantes.');

            return;
        }

        $this->redirectAfterConnecting($result['warnings']);
    }

    /**
     * Conexão com os dados da Cloud API (para quem já configurou o número no painel da Meta).
     */
    public function connectManually(): void
    {
        abort_unless($this->manualConnectionAllowed, 403);

        $this->failure = null;

        $this->validate([
            'phoneNumberId' => ['required', 'regex:/^\d+$/'],
            'businessAccountId' => ['required', 'regex:/^\d+$/'],
            'accessToken' => ['required', 'string', 'min:20'],
        ], [
            'phoneNumberId.regex' => __('Use só os números do identificador.'),
            'businessAccountId.regex' => __('Use só os números do identificador.'),
            'accessToken.min' => __('O token parece incompleto.'),
        ], [
            'phoneNumberId' => __('identificação do número'),
            'businessAccountId' => __('identificação da conta'),
            'accessToken' => __('token de acesso'),
        ]);

        $connector = app(AccountConnector::class);

        try {
            $result = $connector->connect(
                $connector->organizationForNewConnection(app(BusinessRepository::class)),
                $this->phoneNumberId,
                $this->businessAccountId,
                $this->accessToken,
            );
        } catch (WhatsAppRequestFailed $exception) {
            $this->failure = __('A Meta não aceitou esses dados: :error', ['error' => $exception->getMessage()]);

            return;
        }

        $this->reset('accessToken');
        $this->redirectAfterConnecting($result['warnings']);
    }

    /**
     * Confere na Meta se o número continua acessível.
     */
    public function checkConnection(): void
    {
        $account = $this->account;

        if ($account === null) {
            return;
        }

        $isWorking = app(AccountConnector::class)->check($account);
        $this->notice = $isWorking ? __('Tudo certo: seu WhatsApp está conectado.') : null;
        $this->failure = $isWorking ? null : __('A Meta recusou o acesso ao número. Conecte de novo para renovar a permissão.');
        $this->warnings = [];
        unset($this->account);
    }

    public function disconnect(): void
    {
        $account = $this->account;

        if ($account !== null) {
            app(AccountConnector::class)->disconnect($account);
        }

        session()->flash('whatsapp_notice', __('WhatsApp desconectado. Suas conversas continuam guardadas.'));
        $this->redirectRoute('whatsapp.conexao', navigate: true);
    }

    /**
     * @param  list<string>  $warnings
     */
    private function redirectAfterConnecting(array $warnings): void
    {
        session()->flash('whatsapp_notice', __('WhatsApp conectado! As mensagens dos seus clientes já chegam no ServiceFlow.'));
        session()->flash('whatsapp_warnings', $warnings);
        $this->redirectRoute('whatsapp.conexao', navigate: true);
    }
};
?>

@php
    $account = $this->account;
    $hasProblem = $account !== null && ! $account->isConnected();
@endphp

<div>
    <x-page-header title="WhatsApp" :subtitle="__('Conexão do número do seu negócio')" :back="route('inicio')" />

    @if ($notice)
        <p class="mb-4 flex items-start gap-2 rounded-control bg-success-soft px-3 py-2 text-sm text-success" role="status" data-aviso="sucesso">
            <x-icon name="check-circle" class="mt-0.5 size-4 shrink-0" />
            {{ $notice }}
        </p>
    @endif

    @foreach ($warnings as $warning)
        <p class="mb-4 flex items-start gap-2 rounded-control bg-warning-soft px-3 py-2 text-sm text-warning-strong" role="status" data-aviso="atencao">
            <x-icon name="alert" class="mt-0.5 size-4 shrink-0" />
            {{ $warning }}
        </p>
    @endforeach

    @if ($failure)
        <p class="mb-4 flex items-start gap-2 rounded-control bg-danger-soft px-3 py-2 text-sm text-danger" role="alert" data-aviso="erro">
            <x-icon name="alert" class="mt-0.5 size-4 shrink-0" />
            {{ $failure }}
        </p>
    @endif

    @if ($account)
        {{-- Número conectado (ou com problema) --}}
        <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_20rem] lg:items-start lg:gap-6">
            <x-card data-conexao="{{ $account->status->value }}">
                <div class="flex items-start gap-3">
                    <span @class([
                        'grid size-12 shrink-0 place-items-center rounded-full',
                        'bg-success-soft text-success' => ! $hasProblem,
                        'bg-danger-soft text-danger' => $hasProblem,
                    ])>
                        <x-icon name="whatsapp" class="size-6" />
                    </span>
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-lg font-bold text-ink">{{ $account->verified_name ?? __('Seu número') }}</p>
                        <p class="text-sm text-muted">{{ $account->display_phone_number ?? $account->phone_number_id }}</p>
                    </div>
                    <x-badge :tone="$hasProblem ? 'danger' : 'success'">{{ $account->status->label() }}</x-badge>
                </div>

                @if ($hasProblem)
                    <p class="mt-4 rounded-control bg-danger-soft px-3 py-2 text-sm text-danger">
                        {{ __('Não estamos conseguindo acessar este número. Isso acontece quando a permissão é removida no Facebook ou expira. Conecte de novo para voltar a receber as mensagens.') }}
                    </p>
                @else
                    <p class="mt-4 text-sm text-ink/80">
                        {!! __('As mensagens que seus clientes mandarem para este número chegam em <strong>Mensagens</strong>, com sugestões de resposta do assistente. As suas respostas saem por ele.') !!}
                    </p>
                @endif

                <dl class="mt-4 grid grid-cols-2 gap-3 border-t border-line pt-4 text-sm">
                    <div>
                        <dt class="text-muted">{{ __('Conectado em') }}</dt>
                        <dd class="font-semibold text-ink">{{ $account->connected_at ? \App\Support\Formatter::date($account->connected_at) : '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-muted">{{ __('Última verificação') }}</dt>
                        <dd class="font-semibold text-ink">{{ $account->last_checked_at ? \App\Support\Formatter::relative($account->last_checked_at) : '—' }}</dd>
                    </div>
                </dl>

                <div class="mt-5 flex flex-col gap-2 sm:flex-row">
                    @if ($hasProblem)
                        <x-button variant="success" icon="arrow-path" wire:click="checkConnection" wire:loading.attr="disabled" wire:target="checkConnection">{{ __('Verificar de novo') }}</x-button>
                    @else
                        <x-button variant="success" icon="chat" :href="route('mensagens.index')">{{ __('Ir para Mensagens') }}</x-button>
                        <x-button variant="secondary" icon="arrow-path" wire:click="checkConnection" wire:loading.attr="disabled" wire:target="checkConnection">
                            <span wire:loading.remove wire:target="checkConnection">{{ __('Verificar conexão') }}</span>
                            <span wire:loading wire:target="checkConnection">{{ __('Verificando…') }}</span>
                        </x-button>
                    @endif
                    <x-button variant="ghost" icon="x" x-on:click="$dispatch('open-modal', 'desconectar-whatsapp')" class="text-danger hover:bg-danger-soft sm:ml-auto">{{ __('Desconectar') }}</x-button>
                </div>
            </x-card>

            <x-card class="space-y-3 text-sm">
                <h2 class="font-semibold text-ink">{{ __('Bom saber') }}</h2>
                <p class="flex gap-2 text-ink/80"><x-icon name="clock" class="mt-0.5 size-4 shrink-0 text-muted" /> {{ __('Você pode responder livremente até 24 horas depois da última mensagem do cliente.') }}</p>
                <p class="flex gap-2 text-ink/80"><x-icon name="lock" class="mt-0.5 size-4 shrink-0 text-muted" /> {{ __('A permissão fica guardada com segurança. Você pode removê-la a qualquer momento aqui ou no Facebook.') }}</p>
                <p class="flex gap-2 text-ink/80"><x-icon name="sparkles" class="mt-0.5 size-4 shrink-0 text-muted" /> {{ __('Quanto mais o assistente conhece seu negócio, melhores ficam as sugestões.') }} <a href="{{ route('entrevista') }}" class="font-semibold text-brand underline">{{ __('Fazer a entrevista') }}</a></p>
            </x-card>
        </div>

        <x-modal
            name="desconectar-whatsapp"
            :title="__('Desconectar o WhatsApp?')"
            :description="__('As novas mensagens deixam de chegar no ServiceFlow e você não poderá responder por aqui. As conversas já recebidas continuam guardadas.')"
            :confirm-label="__('Desconectar')"
            confirm-action="disconnect"
            variant="danger"
            icon="alert"
        />
    @else
        {{-- Ainda sem número: explica e conecta --}}
        <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_22rem] lg:items-start lg:gap-6">
            <div class="space-y-4">
                <section class="overflow-hidden rounded-card bg-brand p-5 text-white shadow-card lg:p-6" aria-labelledby="titulo-conectar">
                    <span class="grid size-12 place-items-center rounded-full bg-success text-white">
                        <x-icon name="whatsapp" class="size-6" />
                    </span>
                    <h2 id="titulo-conectar" class="mt-4 text-xl font-bold lg:text-2xl">{{ __('Conecte o WhatsApp do seu negócio') }}</h2>
                    <p class="mt-2 max-w-lg text-sm text-white/80">
                        {{ __('É por ele que seus clientes chegam. Com o número conectado, as conversas aparecem no ServiceFlow, o assistente sugere as respostas e você envia orçamentos sem trocar de aplicativo.') }}
                    </p>

                    <div
                        class="mt-5"
                        x-data="{
                            state: 'idle',
                            code: null,
                            signup: null,
                            fromBusinessApp: false,
                            message: null,
                            sdkReady: false,
                            init() {
                                if (! @js($this->embeddedSignupReady)) return;

                                window.addEventListener('message', (event) => this.receive(event));

                                if (window.FB) { this.sdkReady = true; return; }

                                window.fbAsyncInit = () => {
                                    FB.init({ appId: @js((string) config('services.whatsapp.app_id')), autoLogAppEvents: true, xfbml: false, version: @js((string) config('services.whatsapp.graph_api_version')) });
                                    this.sdkReady = true;
                                };

                                const script = document.createElement('script');
                                script.src = @js('https://connect.facebook.net/'.(app()->getLocale() === 'es' ? 'es_LA' : 'pt_BR').'/sdk.js');
                                script.async = true;
                                script.defer = true;
                                script.crossOrigin = 'anonymous';
                                script.onerror = () => { this.state = 'error'; this.message = @js(__('Não foi possível carregar o Facebook. Confira sua internet e recarregue a página.')); };
                                document.head.appendChild(script);
                            },
                            receive(event) {
                                if (! ['https://www.facebook.com', 'https://web.facebook.com'].includes(event.origin)) return;

                                let payload;
                                try { payload = JSON.parse(event.data); } catch { return; }
                                if (payload?.type !== 'WA_EMBEDDED_SIGNUP') return;

                                if (payload.event === 'CANCEL') {
                                    this.state = 'cancelled';
                                } else if (payload.event === 'ERROR') {
                                    this.state = 'error';
                                    this.message = payload.data?.error_message || @js(__('A Meta informou um erro durante a conexão.'));
                                } else if (payload.data?.phone_number_id && payload.data?.waba_id) {
                                    this.signup = payload.data;
                                    this.fromBusinessApp = payload.event === 'FINISH_WHATSAPP_BUSINESS_APP_ONBOARDING';
                                    this.finish();
                                }
                            },
                            start() {
                                this.state = 'waiting';
                                this.code = null;
                                this.signup = null;
                                this.fromBusinessApp = false;
                                this.message = null;

                                FB.login((response) => {
                                    if (response.authResponse?.code) {
                                        this.code = response.authResponse.code;
                                        this.finish();
                                    } else if (this.state === 'waiting') {
                                        this.state = 'cancelled';
                                    }
                                }, {
                                    config_id: @js((string) config('services.whatsapp.config_id')),
                                    response_type: 'code',
                                    override_default_response_type: true,
                                    extras: { setup: {}, featureType: 'whatsapp_business_app_onboarding', sessionInfoVersion: '3' },
                                });
                            },
                            finish() {
                                if (! this.code || ! this.signup || this.state === 'finishing') return;

                                this.state = 'finishing';
                                $wire.finishEmbeddedSignup(this.code, this.signup.phone_number_id, this.signup.waba_id, this.fromBusinessApp)
                                    .then(() => { if (this.state === 'finishing') this.state = 'idle'; });
                            },
                        }"
                    >
                        @if ($this->embeddedSignupReady)
                            <x-button variant="success" size="lg" icon="whatsapp" x-on:click="start()" x-bind:disabled="! sdkReady || state === 'waiting' || state === 'finishing'" class="w-full sm:w-auto" data-acao="conectar-facebook">
                                <span x-show="state !== 'waiting' && state !== 'finishing'">{{ __('Conectar com o Facebook') }}</span>
                                <span x-show="state === 'waiting'" x-cloak>{{ __('Continue na janela da Meta…') }}</span>
                                <span x-show="state === 'finishing'" x-cloak>{{ __('Conectando seu número…') }}</span>
                            </x-button>

                            <p x-show="state === 'waiting'" x-cloak class="mt-3 text-sm text-white/80">{{ __('Uma janela do Facebook foi aberta. Se ela não apareceu, libere as janelas pop-up deste site e tente de novo.') }}</p>
                            <p x-show="state === 'cancelled'" x-cloak class="mt-3 text-sm text-white/80">{{ __('A conexão foi interrompida antes do fim. Quando quiser, é só tocar no botão de novo: o que você já preencheu na Meta fica salvo.') }}</p>
                            <p x-show="state === 'error'" x-cloak class="mt-3 rounded-control bg-white/10 px-3 py-2 text-sm text-white" x-text="message" role="alert"></p>
                        @else
                            <p class="flex items-start gap-2 rounded-control bg-white/10 px-3 py-2 text-sm text-white/90" data-aviso="sem-configuracao">
                                <x-icon name="info" class="mt-0.5 size-4 shrink-0" />
                                {{ __('A conexão com o WhatsApp está sendo preparada e logo estará disponível aqui. Se precisar de ajuda, fale com o nosso suporte.') }}
                            </p>
                        @endif
                    </div>
                </section>

                <x-card>
                    <h2 class="font-semibold text-ink">{{ __('Como funciona') }}</h2>
                    <ol class="mt-4 space-y-4">
                        @foreach ([
                            ['title' => __('Entre com o Facebook'), 'description' => __('Use a conta que administra o seu negócio. Se ainda não tiver uma conta empresarial, dá para criar na hora.')],
                            ['title' => __('Escolha o número'), 'description' => __('Já usa o WhatsApp Business? Escolha esse número e confirme no seu celular: ele continua funcionando no aplicativo. Se preferir um número novo, é só digitar o código que chega por SMS.')],
                            ['title' => __('Pronto para atender'), 'description' => __('As mensagens dos clientes passam a chegar em Mensagens, com sugestões de resposta.')],
                        ] as $index => $step)
                            <li class="flex gap-3">
                                <span class="grid size-8 shrink-0 place-items-center rounded-full bg-brand-soft text-sm font-bold text-brand">{{ $index + 1 }}</span>
                                <div>
                                    <p class="text-sm font-semibold text-ink">{{ $step['title'] }}</p>
                                    <p class="text-sm text-muted">{{ $step['description'] }}</p>
                                </div>
                            </li>
                        @endforeach
                    </ol>
                </x-card>
            </div>

            <div class="space-y-4">
                <x-card class="space-y-3 text-sm">
                    <h2 class="font-semibold text-ink">{{ __('Antes de começar') }}</h2>
                    <p class="flex gap-2 text-ink/80"><x-icon name="phone" class="mt-0.5 size-4 shrink-0 text-muted" /> {{ __('Tenha em mãos o celular do número que vai atender, para receber o código de confirmação.') }}</p>
                    <p class="flex gap-2 text-ink/80"><x-icon name="whatsapp" class="mt-0.5 size-4 shrink-0 text-muted" /> {{ __('Usa o WhatsApp Business? Pode continuar usando: o número segue no seu celular e as conversas também aparecem aqui. Só confira se o aplicativo está atualizado.') }}</p>
                    <p class="flex gap-2 text-ink/80"><x-icon name="lock" class="mt-0.5 size-4 shrink-0 text-muted" /> {{ __('O ServiceFlow nunca vê sua senha do Facebook: você só autoriza o acesso às mensagens do número.') }}</p>
                </x-card>

                {{-- Suporte/testes: dados da Cloud API copiados do painel da Meta (WHATSAPP_MANUAL_CONNECTION) --}}
                @if ($this->manualConnectionAllowed)
                    <x-card x-data="{ open: @js(! $this->embeddedSignupReady || $errors->isNotEmpty()) }">
                        <button type="button" class="flex w-full items-center gap-2 text-left" x-on:click="open = ! open" x-bind:aria-expanded="open" aria-controls="conexao-manual">
                            <span class="flex-1">
                                <span class="block text-sm font-semibold text-ink">{{ __('Já tenho os dados da API') }}</span>
                                <span class="block text-xs text-muted">{{ __('Avançado: para quem configurou o número no painel da Meta') }}</span>
                            </span>
                            <x-icon name="chevron-down" class="size-5 text-muted transition-transform" x-bind:class="open && 'rotate-180'" />
                        </button>

                        <form id="conexao-manual" wire:submit="connectManually" class="mt-4 space-y-3" x-show="open" x-cloak>
                            <x-input wire:model="phoneNumberId" :label="__('Identificação do número (Phone Number ID)')" inputmode="numeric" autocomplete="off" required />
                            <x-input wire:model="businessAccountId" :label="__('Identificação da conta (WABA ID)')" inputmode="numeric" autocomplete="off" required />
                            <x-password-input wire:model="accessToken" :label="__('Token de acesso')" autocomplete="off" :hint="__('Fica guardado criptografado.')" required />
                            <x-button type="submit" variant="secondary" block wire:loading.attr="disabled" wire:target="connectManually">
                                <span wire:loading.remove wire:target="connectManually">{{ __('Conectar com esses dados') }}</span>
                                <span wire:loading wire:target="connectManually">{{ __('Conferindo com a Meta…') }}</span>
                            </x-button>
                        </form>
                    </x-card>
                @endif
            </div>
        </div>
    @endif
</div>
