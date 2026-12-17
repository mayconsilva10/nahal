<?php

use App\Support\Billing\ConversationUsage;
use App\Support\Billing\Plan;
use App\Support\Dashboard;
use App\Support\Demo\BusinessRepository;
use App\Support\Demo\InterviewRepository;
use App\Support\Formatter;
use App\Support\Live\CurrentOrganization;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Início (§7.1): saudação, resumo do dia, sugestões do assistente, o que precisa de atenção e próximos compromissos.
 *
 * Para ver o estado de conta nova sem apagar os dados da demonstração: ?simular=conta-nova.
 */
new #[Title('Início')] class extends Component
{
    public bool $simulateNewAccount = false;

    /**
     * Volta da página de pagamento do Stripe (?assinatura=enviada|cancelada|indisponivel|ativa). Só mostra um aviso:
     * o plano fica ativo quando o webhook do Stripe confirma o pagamento.
     */
    public ?string $checkoutReturn = null;

    public function mount(): void
    {
        $this->simulateNewAccount = request()->query('simular') === 'conta-nova';

        $checkoutReturn = request()->query('assinatura');
        $this->checkoutReturn = in_array($checkoutReturn, ['enviada', 'cancelada', 'indisponivel', 'ativa'], true) ? $checkoutReturn : null;
    }

    /**
     * Aviso da volta da página de pagamento.
     *
     * @return array{tone: 'success'|'info'|'warning', text: string}|null
     */
    #[Computed]
    public function checkoutNotice(): ?array
    {
        return match ($this->checkoutReturn) {
            'enviada' => ['tone' => 'success', 'text' => __('Pagamento enviado! Assim que for confirmado, seu plano fica ativo.')],
            'cancelada' => ['tone' => 'info', 'text' => __('Tudo bem. Você pode assinar quando quiser.')],
            'indisponivel' => ['tone' => 'warning', 'text' => __('Não deu para abrir o pagamento agora. Tente de novo daqui a pouco.')],
            'ativa' => ['tone' => 'success', 'text' => __('Seu plano já está ativo.')],
            default => null,
        };
    }

    /**
     * Marca um item de "Precisa da sua atenção" como visto.
     */
    public function dismiss(string $key): void
    {
        app(Dashboard::class)->dismiss($key);
        unset($this->attentionItems);
    }

    /**
     * Volta a mostrar os itens marcados como vistos.
     */
    public function restoreDismissed(): void
    {
        app(Dashboard::class)->restoreDismissed();
        unset($this->attentionItems);
    }

    #[Computed]
    public function isNewAccount(): bool
    {
        return $this->simulateNewAccount || app(Dashboard::class)->isEmpty();
    }

    /**
     * Faixa do fim do teste grátis (a partir do 10º dia): dias que faltam e o preço na moeda do cliente.
     * Plano é sempre dado real da organização do usuário logado.
     *
     * @return array{days_left: int, price: string}|null
     */
    #[Computed]
    public function trialWarning(): ?array
    {
        $organization = app(CurrentOrganization::class)->ofSignedInUser();

        if ($organization === null || ! $organization->isInTrialWarningPeriod()) {
            return null;
        }

        return [
            'days_left' => $organization->trialDaysLeft(),
            'price' => Plan::formattedPriceFor($organization),
        ];
    }

    /**
     * Aviso do limite de conversas do mês (a partir de 80%). Passar do limite só avisa: o assistente continua respondendo.
     *
     * @return array{level: 'near'|'over', count: int, limit: int, cycle_ends_at: string}|null
     */
    #[Computed]
    public function conversationLimitWarning(): ?array
    {
        $organization = app(CurrentOrganization::class)->ofSignedInUser();
        $warning = $organization === null ? null : app(ConversationUsage::class)->warning($organization);

        if ($warning === null) {
            return null;
        }

        return [...$warning, 'cycle_ends_at' => Formatter::date($warning['cycle_ends_at'])];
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
     * @return array{question: ?string, answers: array<string, mixed>, completed: bool}
     */
    #[Computed]
    public function interview(): array
    {
        return app(InterviewRepository::class)->state();
    }

    /**
     * @return list<array{key: string, icon: string, value: string, label: string, note: ?string, route: string}>
     */
    #[Computed]
    public function stats(): array
    {
        return app(Dashboard::class)->stats();
    }

    /**
     * Quanto os clientes ainda devem de serviços concluídos.
     */
    #[Computed]
    public function outstandingTotal(): float
    {
        return app(Dashboard::class)->outstandingTotal();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function suggestions(): Collection
    {
        return app(Dashboard::class)->assistantSuggestions();
    }

    /**
     * @return list<array{key: string, icon: string, tone: string, title: string, description: string, action: string, url: string}>
     */
    #[Computed]
    public function attentionItems(): array
    {
        return $this->isNewAccount ? [] : app(Dashboard::class)->attentionItems();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function upcoming(): Collection
    {
        return app(Dashboard::class)->upcomingAppointments();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function inProgress(): Collection
    {
        return app(Dashboard::class)->servicesInProgress();
    }

    /**
     * Saudação conforme o horário.
     */
    public function greeting(): string
    {
        return match (true) {
            now()->hour < 12 => __('Bom dia'),
            now()->hour < 18 => __('Boa tarde'),
            default => __('Boa noite'),
        };
    }

    /**
     * Rótulo do dia de um compromisso: "Hoje", "Amanhã" ou "Seg, 14/12".
     */
    public function dayLabel(CarbonInterface $date): string
    {
        return match (true) {
            $date->isToday() => __('Hoje'),
            $date->isTomorrow() => __('Amanhã'),
            default => mb_substr(Formatter::weekday($date), 0, 3).', '.$date->format('d/m'),
        };
    }
};
?>

@php
    $toneClasses = [
        'warning' => 'bg-warning-soft text-warning-strong',
        'info' => 'bg-info-soft text-info',
        'success' => 'bg-success-soft text-success',
        'danger' => 'bg-danger-soft text-danger',
        'neutral' => 'bg-brand-soft text-brand',
    ];
    $attentionCount = count($this->attentionItems);
    $interviewStarted = $this->interview['answers'] !== [];
@endphp

<div class="pb-4">
    {{-- Cabeçalho: logo (celular), saudação e notificações --}}
    <header class="flex items-center justify-between gap-3 pt-4 lg:pt-8">
        <a href="{{ route('inicio') }}" class="lg:hidden" aria-label="ServiceFlow - {{ __('Início') }}">
            <x-logo />
        </a>

        <div class="hidden min-w-0 lg:block">
            <h1 class="text-2xl font-bold text-ink">{{ __(':greeting, :name!', ['greeting' => $this->greeting(), 'name' => $this->profile['owner_first_name']]) }}</h1>
            <p class="text-sm text-muted">{{ \App\Support\Formatter::weekday(now()) }}, {{ \App\Support\Formatter::longDate(now()) }}. {{ __('Aqui está o resumo do seu negócio.') }}</p>
        </div>

        <div class="flex items-center gap-1">
            {{-- Sino: painel com os itens de atenção --}}
            <div x-data="{ open: false }" x-on:keydown.escape.window="open = false" class="relative">
                <button
                    type="button"
                    x-on:click="open = ! open"
                    x-bind:aria-expanded="open"
                    aria-controls="painel-notificacoes"
                    class="relative grid size-11 place-items-center rounded-full text-brand hover:bg-brand-soft"
                    aria-label="{{ $attentionCount > 0 ? trans_choice('Notificações: :count item precisa da sua atenção|Notificações: :count itens precisam da sua atenção', $attentionCount) : __('Notificações') }}"
                >
                    <x-icon name="bell" />
                    @if ($attentionCount > 0)
                        <span class="absolute top-1.5 right-1.5 grid h-4 min-w-4 place-items-center rounded-full bg-warning px-1 text-[10px] font-bold text-brand" aria-hidden="true">{{ $attentionCount }}</span>
                    @endif
                </button>

                <div
                    id="painel-notificacoes"
                    x-show="open"
                    x-cloak
                    x-transition.origin.top.right
                    x-on:click.outside="open = false"
                    class="fixed inset-x-4 top-16 z-40 rounded-card bg-surface shadow-float sm:absolute sm:inset-x-auto sm:top-12 sm:right-0 sm:w-96"
                    role="dialog"
                    aria-label="{{ __('Notificações') }}"
                >
                    <div class="flex items-center justify-between border-b border-line px-4 py-3">
                        <p class="font-semibold text-ink">{{ __('Notificações') }}</p>
                        <button type="button" x-on:click="open = false" class="grid size-9 place-items-center rounded-full text-muted hover:bg-brand-soft" aria-label="{{ __('Fechar notificações') }}">
                            <x-icon name="x" class="size-5" />
                        </button>
                    </div>

                    @if ($attentionCount === 0)
                        <div class="flex flex-col items-center gap-2 px-6 py-8 text-center">
                            <span class="grid size-11 place-items-center rounded-full bg-success-soft text-success"><x-icon name="check-circle" /></span>
                            <p class="text-sm font-semibold text-ink">{{ __('Tudo em dia') }}</p>
                            <p class="text-sm text-muted">{{ __('Nada precisa da sua atenção agora.') }}</p>
                        </div>
                    @else
                        <ul class="max-h-[60dvh] divide-y divide-line overflow-y-auto">
                            @foreach ($this->attentionItems as $item)
                                <li wire:key="notificacao-{{ $item['key'] }}">
                                    <a href="{{ $item['url'] }}" class="flex gap-3 px-4 py-3 hover:bg-background">
                                        <span @class(['grid size-9 shrink-0 place-items-center rounded-full', $toneClasses[$item['tone']] ?? $toneClasses['neutral']])>
                                            <x-icon :name="$item['icon']" class="size-5" />
                                        </span>
                                        <span class="min-w-0">
                                            <span class="block text-sm font-semibold text-ink">{{ $item['title'] }}</span>
                                            <span class="line-clamp-2 text-sm text-muted">{{ $item['description'] }}</span>
                                        </span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                        <a href="#atencao" x-on:click="open = false" class="block border-t border-line px-4 py-3 text-center text-sm font-semibold text-brand hover:bg-background">{{ __('Ver na tela') }}</a>
                    @endif
                </div>
            </div>

            <a href="{{ route('mais') }}" class="grid size-11 place-items-center rounded-full lg:hidden" aria-label="{{ __('Perfil e configurações') }}">
                <x-avatar :name="$this->profile['owner_name']" size="sm" />
            </a>
        </div>
    </header>

    {{-- Saudação (celular) --}}
    <div class="mt-3 lg:hidden">
        <h1 class="text-2xl font-bold text-ink">{{ __(':greeting, :name!', ['greeting' => $this->greeting(), 'name' => $this->profile['owner_first_name']]) }}</h1>
        <p class="text-sm text-muted">{{ __('Aqui está o resumo do seu negócio.') }}</p>
    </div>

    {{-- Volta da página de pagamento do Stripe --}}
    @if ($this->checkoutNotice)
        @php($checkoutNotice = $this->checkoutNotice)
        <div @class([
            'mt-5 flex items-center gap-3 rounded-card p-4 font-semibold',
            'bg-success-soft text-success' => $checkoutNotice['tone'] === 'success',
            'bg-brand-soft text-brand' => $checkoutNotice['tone'] === 'info',
            'bg-warning-soft text-warning-strong' => $checkoutNotice['tone'] === 'warning',
        ]) role="status" data-checkout-notice="{{ $this->checkoutReturn }}">
            <x-icon :name="$checkoutNotice['tone'] === 'warning' ? 'clock' : 'check-circle'" class="shrink-0" />
            <p>{{ $checkoutNotice['text'] }}</p>
        </div>
    @endif

    {{-- Fim do teste grátis (a partir do 10º dia) --}}
    @if ($this->trialWarning)
        <div class="mt-5 flex flex-wrap items-center gap-4 rounded-card bg-warning-soft p-4 text-warning-strong sm:flex-nowrap" role="status" data-trial-warning>
            <span class="grid size-12 shrink-0 place-items-center rounded-full bg-surface text-warning-strong">
                <x-icon name="clock" />
            </span>
            <div class="min-w-0 flex-1">
                <p class="font-semibold">{{ trans_choice('Falta :count dia. Gostou?|Faltam :count dias. Gostou?', $this->trialWarning['days_left']) }}</p>
                <p class="text-sm">{{ __('Continue por :price/mês.', ['price' => $this->trialWarning['price']]) }}</p>
            </div>
            <form method="POST" action="{{ route('assinatura.iniciar') }}" class="w-full sm:w-auto" data-subscribe-form>
                @csrf
                <x-button type="submit" size="lg" icon="check" block class="sm:w-auto">{{ __('Assinar agora') }}</x-button>
            </form>
        </div>
    @endif

    {{-- Limite de conversas do mês (a partir de 80%; acima de 100% o assistente continua respondendo) --}}
    @if ($this->conversationLimitWarning)
        @php($limitWarning = $this->conversationLimitWarning)
        <div class="mt-5 flex items-center gap-4 rounded-card bg-warning-soft p-4 text-warning-strong" role="status" data-conversation-limit="{{ $limitWarning['level'] }}">
            <span class="grid size-12 shrink-0 place-items-center rounded-full bg-surface text-warning-strong">
                <x-icon name="chat" />
            </span>
            <div class="min-w-0 flex-1">
                @if ($limitWarning['level'] === 'over')
                    <p class="font-semibold">{{ __('Seu assistente passou de :limit conversas este mês.', ['limit' => $limitWarning['limit']]) }}</p>
                    <p class="text-sm">{{ __('Ele continua respondendo normalmente até :date. Para o próximo mês, um plano maior é o ideal.', ['date' => $limitWarning['cycle_ends_at']]) }}</p>
                @else
                    <p class="font-semibold">{{ __('Seu assistente já atendeu :count de :limit conversas este mês.', ['count' => $limitWarning['count'], 'limit' => $limitWarning['limit']]) }}</p>
                    <p class="text-sm">{{ __('Tudo continua funcionando. A contagem recomeça em :date.', ['date' => $limitWarning['cycle_ends_at']]) }}</p>
                @endif
            </div>
        </div>
    @endif

    {{-- Convite para a entrevista enquanto ela não estiver concluída --}}
    @unless ($this->interview['completed'])
        <x-card class="mt-5 flex items-center gap-4 border border-line">
            <span class="grid size-12 shrink-0 place-items-center rounded-full bg-brand-soft text-brand">
                <x-icon name="microphone" />
            </span>
            <div class="min-w-0 flex-1">
                <p class="font-semibold text-ink">{{ $interviewStarted ? __('Continue a entrevista') : __('Ensine seu negócio ao assistente') }}</p>
                <p class="text-sm text-muted">
                    {{ $interviewStarted ? __('Faltam poucas perguntas. Você continua de onde parou.') : __('Responda algumas perguntas por voz. É rápido.') }}
                </p>
            </div>
            <x-button :href="route('entrevista')" size="sm" class="hidden shrink-0 sm:inline-flex">{{ $interviewStarted ? __('Continuar') : __('Começar') }}</x-button>
            <a href="{{ route('entrevista') }}" class="grid size-11 shrink-0 place-items-center rounded-full bg-brand text-white sm:hidden" aria-label="{{ $interviewStarted ? __('Continuar entrevista') : __('Começar entrevista') }}">
                <x-icon name="arrow-right" class="size-5" />
            </a>
        </x-card>
    @else
        {{-- Entrevista concluída: atalho permanente para continuar ensinando o assistente --}}
        <x-card class="mt-5 flex items-center gap-4 border border-line">
            <span class="grid size-12 shrink-0 place-items-center rounded-full bg-success-soft text-success">
                <x-icon name="sparkles" />
            </span>
            <div class="min-w-0 flex-1">
                <p class="font-semibold text-ink">{{ __('O assistente conhece :percent% do seu negócio', ['percent' => $this->profile['knowledge_progress']]) }}</p>
                <p class="text-sm text-muted">{{ __('Veja como ele atende seus clientes e ensine mais quando quiser.') }}</p>
            </div>
            <x-button :href="route('conhecimento')" variant="secondary" size="sm" class="hidden shrink-0 sm:inline-flex">{{ __('Ensinar a IA') }}</x-button>
            <a href="{{ route('conhecimento') }}" class="grid size-11 shrink-0 place-items-center rounded-full bg-brand-soft text-brand sm:hidden" aria-label="{{ __('Ensinar a IA') }}">
                <x-icon name="arrow-right" class="size-5" />
            </a>
        </x-card>
    @endunless

    @if ($this->isNewAccount)
        {{-- Conta nova: explica os primeiros passos --}}
        <section class="mt-5" aria-labelledby="primeiros-passos">
            <x-empty-state icon="sparkles" :title="__('Seu negócio está começando por aqui')" :description="__('Ainda não há conversas, orçamentos nem serviços. Siga os passos abaixo e o resumo do dia aparece nesta tela.')">
                <h2 id="primeiros-passos" class="sr-only">{{ __('Primeiros passos') }}</h2>
                <ol class="w-full max-w-sm space-y-2 text-left">
                    <li>
                        <a href="{{ route('entrevista') }}" class="flex min-h-14 items-center gap-3 rounded-control border border-line px-3 hover:bg-background">
                            <span @class(['grid size-8 shrink-0 place-items-center rounded-full text-sm font-bold', 'bg-success text-white' => $this->interview['completed'], 'bg-brand-soft text-brand' => ! $this->interview['completed']])>
                                @if ($this->interview['completed']) <x-icon name="check" class="size-4" /> @else 1 @endif
                            </span>
                            <span class="flex-1 text-sm font-semibold text-ink">{{ __('Ensinar seu negócio ao assistente') }}</span>
                            <x-icon name="chevron-right" class="size-5 text-muted" />
                        </a>
                    </li>
                    <li>
                        <a href="{{ route('servicos.index') }}" class="flex min-h-14 items-center gap-3 rounded-control border border-line px-3 hover:bg-background">
                            <span class="grid size-8 shrink-0 place-items-center rounded-full bg-brand-soft text-sm font-bold text-brand">2</span>
                            <span class="flex-1 text-sm font-semibold text-ink">{{ __('Cadastrar seus serviços e preços') }}</span>
                            <x-icon name="chevron-right" class="size-5 text-muted" />
                        </a>
                    </li>
                    <li>
                        <a href="{{ route('whatsapp.conexao') }}" class="flex min-h-14 items-center gap-3 rounded-control border border-line px-3 hover:bg-background">
                            <span class="grid size-8 shrink-0 place-items-center rounded-full bg-success-soft text-success"><x-icon name="whatsapp" class="size-4" /></span>
                            <span class="flex-1 text-sm font-semibold text-ink">{{ __('Conectar seu WhatsApp') }}</span>
                            <x-icon name="chevron-right" class="size-5 text-muted" />
                        </a>
                    </li>
                </ol>
            </x-empty-state>
        </section>
    @else
        {{-- Cartões de resumo: cada um leva à área correspondente --}}
        <section class="mt-5" aria-label="{{ __('Resumo do dia') }}">
            <ul class="grid grid-cols-2 gap-3 lg:grid-cols-4 lg:gap-4">
                @foreach ($this->stats as $stat)
                    <li>
                        <x-card :href="route($stat['route'])" class="flex h-full flex-col gap-3" data-card="{{ $stat['key'] }}">
                            <span class="grid size-10 place-items-center rounded-control bg-brand-soft text-brand">
                                <x-icon :name="$stat['icon']" class="size-5" />
                            </span>
                            <span>
                                <span class="block whitespace-nowrap text-xl font-bold tracking-tight text-ink sm:text-2xl">{{ $stat['value'] }}</span>
                                <span class="block text-sm leading-snug text-muted">{{ $stat['label'] }}</span>
                            </span>
                            @if ($stat['note'])
                                <x-badge tone="success" class="self-start">{{ $stat['note'] }}</x-badge>
                            @endif
                        </x-card>
                    </li>
                @endforeach
            </ul>
        </section>

        {{-- Dinheiro a receber de serviços já feitos: leva ao Financeiro --}}
        @if ($this->outstandingTotal > 0)
            <a href="{{ route('financeiro.index') }}" class="mt-4 flex min-h-20 items-center gap-4 rounded-card border border-warning/40 bg-warning-soft p-4 shadow-card transition-colors hover:border-warning lg:p-5" data-card="falta-receber">
                <span class="grid size-12 shrink-0 place-items-center rounded-full bg-surface text-warning-strong">
                    <x-icon name="banknotes" />
                </span>
                <span class="min-w-0 flex-1">
                    <span class="block text-sm font-semibold text-warning-strong">{{ __('Falta receber') }}</span>
                    <span class="block text-xl font-bold tracking-tight text-ink sm:text-2xl">{{ Formatter::money($this->outstandingTotal) }}</span>
                    <span class="block text-sm text-muted">{{ __('Serviços já feitos que o cliente ainda não pagou.') }}</span>
                </span>
                <x-icon name="chevron-right" class="size-5 shrink-0 text-warning-strong" />
            </a>
        @endif

        {{-- Assistente IA --}}
        @php($suggestionCount = $this->suggestions->count())
        <a href="{{ $suggestionCount > 0 ? route('mensagens.show', $this->suggestions->first()['id']) : route('mensagens.index') }}" class="mt-4 flex min-h-20 items-center gap-4 rounded-card bg-brand p-4 text-white shadow-card transition-colors hover:bg-brand-hover lg:p-5" data-card="assistente">
            <span class="grid size-12 shrink-0 place-items-center rounded-full bg-white/10">
                <x-icon name="sparkles" />
            </span>
            <span class="min-w-0 flex-1">
                <span class="block font-semibold">{{ __('Assistente IA') }}</span>
                <span class="block text-sm text-white/80">
                    @if ($suggestionCount === 0)
                        {{ __('Nenhuma conversa esperando resposta agora.') }}
                    @else
                        {{ trans_choice(':count sugestão de resposta para suas conversas|:count sugestões de resposta para suas conversas', $suggestionCount) }}
                        <span class="hidden sm:inline">({{ $this->suggestions->pluck('contact_name')->join(', ', ' '.__('e').' ') }})</span>
                    @endif
                </span>
            </span>
            <x-icon name="arrow-right" class="size-5 shrink-0" />
        </a>

        <div class="mt-6 grid gap-6 lg:grid-cols-5">
            {{-- Precisa da sua atenção --}}
            <section id="atencao" class="scroll-mt-24 lg:col-span-3" aria-labelledby="titulo-atencao">
                <div class="mb-3 flex items-center justify-between">
                    <h2 id="titulo-atencao" class="text-lg font-bold text-ink">{{ __('Precisa da sua atenção') }}</h2>
                    @if ($attentionCount > 0)
                        <x-badge tone="warning">{{ $attentionCount }}</x-badge>
                    @endif
                </div>

                @if ($attentionCount === 0)
                    <x-empty-state icon="check-circle" :title="__('Tudo em dia')" :description="__('Nada precisa da sua atenção agora. Avisamos aqui quando algo depender de você.')">
                        <x-button variant="ghost" size="sm" wire:click="restoreDismissed" icon="arrow-path">{{ __('Mostrar itens vistos') }}</x-button>
                    </x-empty-state>
                @else
                    <x-card :padding="false" class="divide-y divide-line overflow-hidden">
                        @foreach ($this->attentionItems as $item)
                            <div wire:key="atencao-{{ $item['key'] }}" class="flex gap-3 p-4" wire:loading.class="opacity-50" wire:target="dismiss('{{ $item['key'] }}')">
                                <span @class(['grid size-10 shrink-0 place-items-center rounded-full', $toneClasses[$item['tone']] ?? $toneClasses['neutral']])>
                                    <x-icon :name="$item['icon']" class="size-5" />
                                </span>
                                <div class="min-w-0 flex-1">
                                    <p class="font-semibold text-ink">{{ $item['title'] }}</p>
                                    <p class="line-clamp-2 text-sm text-muted">{{ $item['description'] }}</p>
                                    <div class="mt-2 flex flex-wrap gap-2">
                                        <x-button :href="$item['url']" variant="secondary" size="sm" icon-right="arrow-right">{{ $item['action'] }}</x-button>
                                        <x-button variant="ghost" size="sm" wire:click="dismiss('{{ $item['key'] }}')">
                                            <span wire:loading.remove wire:target="dismiss('{{ $item['key'] }}')">{{ __('Marcar como visto') }}</span>
                                            <span wire:loading wire:target="dismiss('{{ $item['key'] }}')">{{ __('Salvando...') }}</span>
                                        </x-button>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </x-card>
                @endif
            </section>

            <div class="flex flex-col gap-6 lg:col-span-2">
                {{-- Próximos compromissos --}}
                <section aria-labelledby="titulo-compromissos">
                    <div class="mb-3 flex items-center justify-between">
                        <h2 id="titulo-compromissos" class="text-lg font-bold text-ink">{{ __('Próximos compromissos') }}</h2>
                        <a href="{{ route('agenda.index') }}" class="inline-flex min-h-11 items-center text-sm font-semibold text-brand hover:underline">{{ __('Ver agenda') }}</a>
                    </div>

                    @if ($this->upcoming->isEmpty())
                        <x-empty-state icon="calendar" :title="__('Agenda livre')" :description="__('Nenhum compromisso marcado a partir de hoje.')">
                            <x-button :href="route('agenda.create')" variant="secondary" size="sm" icon="plus">{{ __('Agendar serviço') }}</x-button>
                        </x-empty-state>
                    @else
                        <x-card :padding="false" class="divide-y divide-line overflow-hidden">
                            @foreach ($this->upcoming as $appointment)
                                <a href="{{ route('agenda.index', ['dia' => $appointment['starts_at']->toDateString()]) }}" wire:key="compromisso-{{ $appointment['id'] }}" class="flex gap-3 px-4 py-3 hover:bg-background">
                                    <span class="w-14 shrink-0 border-l-2 border-brand pl-2">
                                        <span class="block text-sm font-bold text-ink">{{ \App\Support\Formatter::time($appointment['starts_at']) }}</span>
                                        <span class="block text-xs text-muted">{{ $this->dayLabel($appointment['starts_at']) }}</span>
                                    </span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate text-sm font-semibold text-ink">{{ $appointment['service'] }}</span>
                                        <span class="block truncate text-sm text-muted">{{ $appointment['client_name'] }}</span>
                                        <span class="block truncate text-xs text-muted">{{ $appointment['address'] }}</span>
                                    </span>
                                </a>
                            @endforeach
                        </x-card>
                    @endif
                </section>

                {{-- Serviços em andamento --}}
                @if ($this->inProgress->isNotEmpty())
                    <section aria-labelledby="titulo-andamento">
                        <h2 id="titulo-andamento" class="mb-3 text-lg font-bold text-ink">{{ __('Serviços em andamento') }}</h2>
                        <x-card :padding="false" class="divide-y divide-line overflow-hidden">
                            @foreach ($this->inProgress as $order)
                                <x-list-item
                                    wire:key="ordem-{{ $order['id'] }}"
                                    :href="route('ordens-de-servico.show', $order['id'])"
                                    icon="wrench"
                                    :title="$order['client_name']"
                                    :subtitle="$order['service']"
                                    chevron
                                >
                                    <x-badge>{{ __($order['status']) }}</x-badge>
                                </x-list-item>
                            @endforeach
                        </x-card>
                    </section>
                @endif
            </div>
        </div>
    @endif
</div>
