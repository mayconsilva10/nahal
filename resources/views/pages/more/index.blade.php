<?php

use App\Enums\PlanStatus;
use App\Models\User;
use App\Support\Ai\KnowledgeCoach;
use App\Support\Auth\SignsOut;
use App\Support\ConversationInbox;
use App\Support\Demo\BusinessRepository;
use App\Support\Live\CurrentOrganization;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Mais (§7.9): quem entrou (nome e foto), perfil, assistente, áreas de trabalho que não cabem na barra do celular, dinheiro e conta.
 */
new #[Title('Mais')] class extends Component
{
    use SignsOut;

    #[Computed]
    public function user(): ?User
    {
        /** @var User|null $user */
        $user = Auth::user();

        return $user;
    }

    /**
     * Nome mostrado no topo: o da pessoa; sem ele (ex.: Apple sem nome), o do dono ou o do negócio.
     */
    #[Computed]
    public function displayName(): string
    {
        return collect([$this->user?->name, $this->profile['owner_name'], $this->profile['business_name']])->first(fn (?string $name): bool => filled($name)) ?? __('Você');
    }

    /**
     * @return array<string, mixed>
     */
    #[Computed]
    public function profile(): array
    {
        return app(BusinessRepository::class)->profile();
    }

    /**
     * @return array{known: int, total: int}
     */
    #[Computed]
    public function knowledge(): array
    {
        $topics = app(KnowledgeCoach::class)->topics();

        return [
            'known' => count(array_filter($topics, fn (array $topic): bool => $topic['confirmed'])),
            'total' => count($topics),
        ];
    }

    #[Computed]
    public function answersByItself(): bool
    {
        return app(ConversationInbox::class)->autoReplyEnabled();
    }

    /**
     * Situação do plano em poucas palavras para o atalho "Meu plano".
     */
    #[Computed]
    public function planSummary(): string
    {
        $organization = app(CurrentOrganization::class)->ofSignedInUser();

        return match (true) {
            $organization === null => __('Situação, uso do mês e pagamento'),
            $organization->planPauseReason() !== null => __('Pausado'),
            $organization->plan_status === PlanStatus::Trial => trans_choice('Teste grátis — falta :count dia|Teste grátis — faltam :count dias', $organization->trialDaysLeft()),
            default => __('Ativo'),
        };
    }

    #[Computed]
    public function connectedNumber(): ?string
    {
        return app(ConversationInbox::class)->connectedNumber();
    }
};
?>

<div class="mx-auto w-full max-w-2xl pb-8">
    <x-page-header :title="__('Mais')" />

    {{-- Quem entrou --}}
    <x-card :href="route('mais.perfil')" :padding="false" class="flex items-center gap-4 p-4">
        <x-avatar :name="$this->displayName" :src="$this->user?->avatar_url" size="lg" />
        <div class="min-w-0 flex-1">
            <p class="truncate text-lg font-bold text-ink">{{ $this->displayName }}</p>
            <p class="truncate text-sm text-muted">{{ collect([$this->profile['business_name'] ?: __('Seu negócio'), filled($this->profile['activity']) ? __($this->profile['activity']) : null])->filter()->implode(' · ') }}</p>
        </div>
        <span class="hidden text-sm font-semibold text-brand sm:inline">{{ __('Ver perfil') }}</span>
        <x-icon name="chevron-right" class="size-5 text-muted" />
    </x-card>

    {{-- Assistente --}}
    <section class="mt-6" aria-labelledby="grupo-assistente">
        <h2 id="grupo-assistente" class="mb-2 text-sm font-semibold text-muted">{{ __('Seu assistente') }}</h2>
        <x-card :padding="false" class="divide-y divide-line">
            <x-list-item :href="route('conhecimento')" icon="sparkles" :title="__('Ensinar o assistente')" :subtitle="__('Ele já sabe :known de :total coisas', ['known' => $this->knowledge['known'], 'total' => $this->knowledge['total']])" chevron />
            <x-list-item :href="route('mais.assistente')" icon="cog" :title="__('Como o assistente trabalha')" :subtitle="$this->answersByItself ? __('Responde sozinho o que já sabe') : __('Escreve a resposta e você decide se envia')" chevron />
            <x-list-item :href="route('triagem.index')" icon="clipboard-check" :title="__('Ficha de triagem')" :subtitle="__('O que ele pergunta aos novos clientes antes de passar para você')" chevron />
        </x-card>
    </section>

    {{-- Áreas que no celular não estão na barra de baixo --}}
    <section class="mt-6 lg:hidden" aria-labelledby="grupo-trabalho">
        <h2 id="grupo-trabalho" class="mb-2 text-sm font-semibold text-muted">{{ __('Seu trabalho') }}</h2>
        <x-card :padding="false" class="divide-y divide-line">
            <x-list-item :href="route('clientes.index')" icon="users" :title="__('Clientes')" :subtitle="__('Quem já falou com você')" chevron />
            <x-list-item :href="route('orcamentos.index')" icon="document" :title="__('Orçamentos')" :subtitle="__('Preços que você mandou aos clientes')" chevron />
            <x-list-item :href="route('ordens-de-servico.index')" icon="clipboard-check" :title="__('Ordens de serviço')" :subtitle="__('Serviços combinados e feitos')" chevron />
        </x-card>
    </section>

    {{-- Seu dinheiro --}}
    <section class="mt-6" aria-labelledby="grupo-dinheiro">
        <h2 id="grupo-dinheiro" class="mb-2 text-sm font-semibold text-muted">{{ __('Seu dinheiro') }}</h2>
        <x-card :padding="false" class="divide-y divide-line">
            <x-list-item :href="route('financeiro.index')" icon="banknotes" :title="__('Financeiro')" :subtitle="__('Quanto entrou e quanto falta receber')" chevron />
            <x-list-item :href="route('relatorios.index')" icon="chart-bar" :title="__('Relatórios')" :subtitle="__('Como seu negócio está indo no mês')" chevron />
        </x-card>
    </section>

    {{-- Conta --}}
    <section class="mt-6" aria-labelledby="grupo-conta">
        <h2 id="grupo-conta" class="mb-2 text-sm font-semibold text-muted">{{ __('Conta') }}</h2>
        <x-card :padding="false" class="divide-y divide-line">
            <x-list-item :href="route('meu-plano')" icon="credit-card" :title="__('Meu plano')" :subtitle="$this->planSummary" chevron data-more-plan />
            <x-list-item :href="route('mais.perfil')" icon="briefcase" :title="__('Perfil do negócio')" :subtitle="__('Nome, atividade, cidade e contato')" chevron />
            <x-list-item :href="route('mais.acesso')" icon="lock" :title="__('Como você entra')" :subtitle="__('Contas ligadas e sua senha')" chevron />
            <x-list-item :href="route('whatsapp.conexao')" icon="whatsapp" :title="__('Conexão do WhatsApp')" :subtitle="$this->connectedNumber ? __('Conectado: :number', ['number' => $this->connectedNumber]) : __('Ainda não conectado')" chevron>
                <x-badge :tone="$this->connectedNumber ? 'success' : 'warning'">{{ $this->connectedNumber ? __('Conectado') : __('Não conectado') }}</x-badge>
            </x-list-item>
            <x-list-item :href="route('mais.configuracoes')" icon="cog" :title="__('Configurações')" :subtitle="__('Sua conta e seus dados')" chevron />
            <x-list-item :href="route('mais.ajuda')" icon="question" :title="__('Ajuda e suporte')" :subtitle="__('Dúvidas comuns, explicadas de um jeito simples')" chevron />
        </x-card>
    </section>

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
</div>
