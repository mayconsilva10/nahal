<?php

use App\Support\Auth\SignsOut;
use App\Support\ConversationInbox;
use App\Support\Demo\BusinessRepository;
use App\Support\Demo\DemoStore;
use App\Support\Live\CurrentOrganization;
use App\Support\Localization;
use App\Support\Privacy\OrganizationDeletion;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Stripe\Exception\ApiErrorException;

/**
 * Configurações (§7.9): conta, idioma das telas, conexão do WhatsApp, sair e, na demonstração, voltar aos dados de exemplo.
 */
new #[Title('Configurações')] class extends Component
{
    use SignsOut;

    /**
     * @return array<string, mixed>
     */
    #[Computed]
    public function profile(): array
    {
        return app(BusinessRepository::class)->profile();
    }

    #[Computed]
    public function connectedNumber(): ?string
    {
        return app(ConversationInbox::class)->connectedNumber();
    }

    #[Computed]
    public function isDemo(): bool
    {
        return app(CurrentOrganization::class)->get() === null;
    }

    /**
     * Quem tem um negócio cadastrado pode baixar os dados dele (mesmo antes de conectar o WhatsApp).
     */
    #[Computed]
    public function hasOwnOrganization(): bool
    {
        return app(CurrentOrganization::class)->ofSignedInUser() !== null;
    }

    /**
     * Troca o idioma das telas de quem entrou e recarrega a página já no novo idioma.
     */
    public function changeLocale(string $locale): void
    {
        if (! Localization::isSupportedLocale($locale)) {
            return;
        }

        Auth::user()->update(['locale' => $locale]);

        session()->flash('locale_notice', __('Pronto! As telas agora estão em português.', [], $locale));
        $this->redirectRoute('mais.configuracoes');
    }

    /**
     * "Apagar minha conta": cancela o plano no Stripe, apaga o negócio inteiro, tira do login e leva à tela de entrar.
     * Se o Stripe não responder, nada é apagado e a tela avisa para tentar de novo.
     */
    public function deleteAccount(OrganizationDeletion $deletion): void
    {
        $organization = app(CurrentOrganization::class)->ofSignedInUser();

        if ($organization === null) {
            return;
        }

        try {
            $deletion->delete($organization);
        } catch (ApiErrorException $exception) {
            report($exception);
            session()->flash('deletion_failed', __('Não conseguimos apagar sua conta agora. Tente de novo em alguns minutos.'));
            $this->redirectRoute('mais.configuracoes');

            return;
        }

        Auth::guard('web')->logout();
        session()->invalidate();
        session()->regenerateToken();
        session()->flash('status', __('Sua conta foi apagada. Obrigado por ter usado o ServiceFlow.'));

        $this->redirectRoute('entrar');
    }

    /**
     * Desfaz tudo o que foi mudado na demonstração e continua conectado.
     */
    public function restoreDemo(DemoStore $store): void
    {
        if (! $this->isDemo) {
            return;
        }

        $store->reset();

        session()->flash('demo_notice', __('Pronto! Os dados de exemplo voltaram ao começo.'));
        $this->redirectRoute('mais.configuracoes');
    }
};
?>

<div class="mx-auto w-full max-w-2xl pb-8">
    <x-page-header :title="__('Configurações')" :back="route('mais')" />

    @if (session('demo_notice'))
        <div class="mb-4 flex items-start gap-3 rounded-card bg-success-soft p-4 text-sm font-semibold text-ink" role="status">
            <x-icon name="check-circle" class="size-5 shrink-0 text-success" />
            <p>{{ session('demo_notice') }}</p>
        </div>
    @endif

    <section aria-labelledby="sua-conta">
        <h2 id="sua-conta" class="mb-2 text-sm font-semibold text-muted">{{ __('Sua conta') }}</h2>
        <x-card :padding="false" class="divide-y divide-line">
            <x-list-item :href="route('mais.perfil')" icon="user" :title="$this->profile['owner_name'] ?: __('Seu nome')" :subtitle="$this->profile['email'] ?: __('Sem e-mail cadastrado')" chevron />
            <x-list-item :href="route('mais.acesso')" icon="lock" :title="__('Como você entra')" :subtitle="__('Contas ligadas e sua senha')" chevron />
            <x-list-item :href="route('whatsapp.conexao')" icon="whatsapp" :title="__('WhatsApp do negócio')" :subtitle="$this->connectedNumber ? __('Conectado: :number', ['number' => $this->connectedNumber]) : __('Ainda não conectado')" chevron />
            <x-list-item :href="route('mais.assistente')" icon="sparkles" :title="__('Como o assistente trabalha')" :subtitle="__('Quem envia as respostas e o que ele pode fazer')" chevron />
        </x-card>
    </section>

    <section class="mt-6" aria-labelledby="idioma">
        <h2 id="idioma" class="mb-2 text-sm font-semibold text-muted">{{ __('Idioma') }}</h2>

        @if (session('locale_notice'))
            <div class="mb-3 flex items-start gap-3 rounded-card bg-success-soft p-4 text-sm font-semibold text-ink" role="status">
                <x-icon name="check-circle" class="size-5 shrink-0 text-success" />
                <p>{{ session('locale_notice') }}</p>
            </div>
        @endif

        <div class="grid grid-cols-2 gap-3">
            @foreach (\App\Support\Localization::locales() as $code => $languageName)
                @php($isCurrent = app()->getLocale() === $code)
                <button
                    type="button"
                    wire:click="changeLocale('{{ $code }}')"
                    wire:key="idioma-{{ $code }}"
                    lang="{{ str_replace('_', '-', $code) }}"
                    aria-pressed="{{ $isCurrent ? 'true' : 'false' }}"
                    @class([
                        'flex min-h-14 items-center justify-center gap-2 rounded-card border-2 px-4 py-3 font-semibold text-ink transition-colors',
                        'border-brand bg-brand-soft' => $isCurrent,
                        'border-line bg-surface hover:border-brand' => ! $isCurrent,
                    ])
                >
                    @if ($isCurrent)
                        <x-icon name="check-circle" class="size-5 shrink-0" />
                    @endif
                    {{ $languageName }}
                </button>
            @endforeach
        </div>
    </section>

    @if ($this->hasOwnOrganization)
        <section class="mt-6" aria-labelledby="seus-dados" data-privacy-section>
            <h2 id="seus-dados" class="mb-2 text-sm font-semibold text-muted">{{ __('Seus dados') }}</h2>
            <x-card class="flex flex-col gap-3">
                <p class="text-sm text-ink">{{ __('Baixe uma cópia de tudo o que o ServiceFlow guarda do seu negócio: clientes, conversas, orçamentos, agenda e dinheiro.') }}</p>
                <form method="POST" action="{{ route('meus-dados.baixar') }}" data-privacy-action="export">
                    @csrf
                    <x-button type="submit" variant="secondary" icon="arrow-down-tray" block>{{ __('Baixar meus dados') }}</x-button>
                </form>
            </x-card>
            <x-card class="mt-3 flex flex-col gap-3" data-privacy-action="delete">
                @if (session('deletion_failed'))
                    <p class="rounded-card bg-danger-soft p-3 text-sm font-semibold text-ink" role="alert">{{ session('deletion_failed') }}</p>
                @endif
                <p class="text-sm text-ink">{{ __('Não quer mais usar o ServiceFlow? Você pode apagar sua conta e tudo o que é do seu negócio.') }}</p>
                <x-button variant="danger" icon="trash" x-on:click="$dispatch('open-modal', 'apagar-conta')" block>{{ __('Apagar minha conta') }}</x-button>
            </x-card>
        </section>
    @endif

    @if ($this->isDemo)
        <section class="mt-6" aria-labelledby="demonstracao">
            <h2 id="demonstracao" class="mb-2 text-sm font-semibold text-muted">{{ __('Demonstração') }}</h2>
            <x-card class="flex flex-col gap-3">
                <p class="text-sm text-ink">{{ __('Você está usando dados de exemplo. Se mexeu bastante e quer começar de novo, é só voltar ao começo.') }}</p>
                <x-button variant="secondary" icon="arrow-path" x-on:click="$dispatch('open-modal', 'restaurar-demonstracao')" block>{{ __('Voltar os dados de exemplo ao começo') }}</x-button>
            </x-card>
        </section>
    @endif

    <section class="mt-6">
        <x-button variant="secondary" icon="logout" x-on:click="$dispatch('open-modal', 'sair-da-conta')" block>{{ __('Sair da conta') }}</x-button>
    </section>

    <x-modal
        name="sair-da-conta"
        :title="__('Sair da conta?')"
        :description="__('Para voltar, é só entrar de novo do mesmo jeito que você entrou hoje.')"
        :confirm-label="__('Sair')"
        confirm-action="signOut"
        icon="logout"
    />

    @if ($this->hasOwnOrganization)
        <x-modal
            name="apagar-conta"
            :title="__('Apagar sua conta para sempre?')"
            :description="__('Vamos parar de cobrar o seu plano e apagar seus clientes, conversas, orçamentos, agenda e dinheiro. O assistente para de responder no WhatsApp. Isso não tem volta. Se quiser guardar uma cópia, baixe seus dados antes.')"
            :confirm-label="__('Sim, apagar tudo')"
            :cancel-label="__('Não, voltar')"
            confirm-action="deleteAccount"
            variant="danger"
            icon="trash"
        />
    @endif

    @if ($this->isDemo)
        <x-modal
            name="restaurar-demonstracao"
            :title="__('Voltar os dados de exemplo ao começo?')"
            :description="__('Tudo o que você mudou na demonstração (clientes, orçamentos, agenda, o que ensinou ao assistente) será desfeito.')"
            :confirm-label="__('Voltar ao começo')"
            confirm-action="restoreDemo"
            variant="danger"
            icon="arrow-path"
        />
    @endif
</div>
