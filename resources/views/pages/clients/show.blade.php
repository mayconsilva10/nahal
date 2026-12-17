<?php

use App\Support\ClientOverview;
use App\Support\Demo\ClientRepository;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Detalhes do cliente (§7.8): contato, endereços, conversas, orçamentos, serviços e histórico de interações.
 */
new class extends Component
{
    public int $clientId;

    public ?string $notice = null;

    public function mount(int $client): void
    {
        app(ClientRepository::class)->findOrFail($client);

        $this->clientId = $client;
        $this->notice = session('client_notice');
    }

    /**
     * Muda a situação do cliente direto da página de detalhes.
     */
    public function setStatus(string $status): void
    {
        if (! in_array($status, ClientRepository::STATUSES, true)) {
            return;
        }

        app(ClientRepository::class)->save(['id' => $this->clientId, 'status' => $status]);
        $this->notice = __('Situação alterada para ":status".', ['status' => __($status)]);
        unset($this->client);
    }

    /**
     * Aceita o que o assistente descobriu na conversa. No endereço, $mode "other" guarda como outro endereço.
     */
    public function acceptSuggestion(string $suggestionId, string $mode = 'replace'): void
    {
        $this->notice = app(ClientRepository::class)->acceptSuggestion($this->clientId, $suggestionId, $mode === 'other' ? 'other' : 'replace');
        unset($this->client);
    }

    public function dismissSuggestion(string $suggestionId): void
    {
        app(ClientRepository::class)->dismissSuggestion($this->clientId, $suggestionId);
        $this->notice = __('Certo, o cadastro ficou como estava.');
        unset($this->client);
    }

    /**
     * @return array<string, mixed>
     */
    #[Computed]
    public function client(): array
    {
        return app(ClientRepository::class)->findOrFail($this->clientId);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function conversations(): Collection
    {
        return app(ClientOverview::class)->conversations($this->clientId);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function quotes(): Collection
    {
        return app(ClientOverview::class)->quotes($this->clientId);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function serviceOrders(): Collection
    {
        return app(ClientOverview::class)->serviceOrders($this->clientId);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function upcomingAppointments(): Collection
    {
        return app(ClientOverview::class)->upcomingAppointments($this->clientId);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function timeline(): Collection
    {
        return app(ClientOverview::class)->timeline($this->client);
    }

    public function render(): mixed
    {
        return $this->view()->title($this->client['name']);
    }
};
?>

@php
    $client = $this->client;
    $overview = app(\App\Support\ClientOverview::class);
    $conversationRepository = app(\App\Support\ConversationInbox::class);
    $lastContact = $overview->lastContactAt($client);
    $latestConversation = $this->conversations->first();
    $phoneWaId = \App\Support\Phone::waId($client['phone']);
    $fullAddress = \App\Support\Demo\ClientRepository::fullAddress($client);
    $quoteUrl = route('orcamentos.create', array_filter(['cliente' => $client['id'], 'conversa' => $latestConversation['id'] ?? null]));
    $assistantMarks = $client['assistant_filled'] ?? [];
    $suggestions = \App\Support\Demo\ClientRepository::pendingSuggestions($client);
@endphp

<div>
    <x-page-header :title="$client['name']" :subtitle="__('Cliente')" :back="route('clientes.index')">
        <x-slot:actions>
            <x-button variant="secondary" size="sm" :href="route('clientes.edit', $client['id'])" icon="pencil">{{ __('Editar') }}</x-button>
        </x-slot:actions>
    </x-page-header>

    @if ($notice)
        <p class="mb-4 flex items-start gap-2 rounded-control bg-success-soft px-3 py-2 text-sm text-success" role="status">
            <x-icon name="check-circle" class="mt-0.5 size-4 shrink-0" />
            {{ $notice }}
        </p>
    @endif

    @if ($suggestions !== [])
        <section class="mb-4 rounded-card border border-info/20 bg-info-soft p-4 lg:p-5" aria-labelledby="titulo-sugestoes" data-sugestoes-assistente>
            <h2 id="titulo-sugestoes" class="flex items-center gap-2 font-semibold text-ink">
                <x-icon name="sparkles" class="size-5 text-info" />
                {{ __('O assistente descobriu na conversa') }}
            </h2>
            <p class="mt-1 text-sm text-muted">{{ __('Confira e escolha. Nada muda no cadastro sem o seu toque.') }}</p>

            <ul class="mt-3 space-y-2">
                @foreach ($suggestions as $suggestion)
                    @php
                        $value = $suggestion['type'] === 'address' ? \App\Support\Demo\ClientRepository::fullAddress($suggestion['value']) : $suggestion['value'];
                        $question = match ($suggestion['type']) {
                            'name' => __('Disse que se chama'),
                            'email' => __('Informou o e-mail'),
                            'interest' => __('Procura'),
                            'address' => $fullAddress === '' ? __('Informou o endereço') : __('Informou outro endereço'),
                            'status' => __('Pediu orçamento. Mudar a situação para'),
                            default => '',
                        };
                        $current = match ($suggestion['type']) {
                            'name' => $client['name'],
                            'email' => $client['email'],
                            'interest' => $client['interest'],
                            'address' => $fullAddress ?: null,
                            default => null,
                        };
                        $acceptLabel = match ($suggestion['type']) {
                            'name' => __('Usar este nome'),
                            'status' => __('Mudar situação'),
                            default => $current ? __('Trocar') : __('Guardar'),
                        };
                    @endphp
                    <li class="rounded-control bg-surface p-3 shadow-card" wire:key="sugestao-{{ $suggestion['id'] }}" data-sugestao="{{ $suggestion['type'] }}">
                        <p class="text-sm text-ink">{{ $question }} <span class="font-semibold">{{ $suggestion['type'] === 'status' ? __($value) : $value }}</span>{{ $suggestion['type'] === 'status' ? '?' : '.' }}</p>
                        @if ($current)
                            <p class="mt-0.5 text-xs text-muted">{{ __('Hoje no cadastro:') }} {{ $current }}</p>
                        @endif
                        @if (filled($suggestion['evidence']))
                            <p class="mt-1 text-xs text-muted italic">{{ __('O cliente disse:') }} “{{ $suggestion['evidence'] }}”</p>
                        @endif
                        <div class="mt-3 flex flex-wrap gap-2">
                            @if ($suggestion['type'] === 'address' && $fullAddress !== '')
                                <x-button size="sm" wire:click="acceptSuggestion('{{ $suggestion['id'] }}', 'other')" data-acao="guardar-outro">{{ __('Guardar como outro endereço') }}</x-button>
                                <x-button size="sm" variant="secondary" wire:click="acceptSuggestion('{{ $suggestion['id'] }}')" data-acao="trocar">{{ __('Trocar o principal') }}</x-button>
                            @else
                                <x-button size="sm" wire:click="acceptSuggestion('{{ $suggestion['id'] }}')" data-acao="aceitar">{{ $acceptLabel }}</x-button>
                            @endif
                            <x-button size="sm" variant="ghost" wire:click="dismissSuggestion('{{ $suggestion['id'] }}')" data-acao="descartar">{{ __('Não, deixar como está') }}</x-button>
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <div class="grid gap-4 lg:grid-cols-[20rem_minmax(0,1fr)] lg:items-start lg:gap-6">
        {{-- Coluna: dados do cliente --}}
        <div class="space-y-4">
            <x-card>
                <div class="flex items-center gap-3">
                    <x-avatar :name="$client['name']" size="lg" />
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-lg font-bold text-ink">{{ $client['name'] }}</p>
                        @if ($client['interest'])
                            <p class="truncate text-sm text-muted">{{ $client['interest'] }}</p>
                            @include('partials.assistant-note', ['mark' => $assistantMarks['interest'] ?? null])
                        @endif
                    </div>
                </div>

                <div class="mt-3 flex flex-wrap items-center gap-2">
                    <x-badge data-situacao>{{ __($client['status']) }}</x-badge>
                    <span class="text-xs text-muted">
                        {{ __('Último contato:') }} {{ $lastContact ? \App\Support\Formatter::relative($lastContact) : __('nenhum ainda') }}
                    </span>
                </div>

                <div class="mt-4 grid grid-cols-3 gap-2">
                    @if ($latestConversation)
                        <a href="{{ route('mensagens.show', $latestConversation['id']) }}" class="flex min-h-16 flex-col items-center justify-center gap-1 rounded-control bg-success-soft text-xs font-semibold text-success hover:bg-success/15" data-atalho="conversa">
                            <x-icon name="whatsapp" class="size-5" /> {{ __('Conversa') }}
                        </a>
                    @else
                        <a href="{{ \App\Support\Phone::whatsAppLink((string) $phoneWaId) }}" target="_blank" rel="noopener" class="flex min-h-16 flex-col items-center justify-center gap-1 rounded-control bg-success-soft text-xs font-semibold text-success hover:bg-success/15" data-atalho="whatsapp">
                            <x-icon name="whatsapp" class="size-5" /> WhatsApp
                        </a>
                    @endif
                    <a href="{{ \App\Support\Phone::callLink((string) $phoneWaId) }}" class="flex min-h-16 flex-col items-center justify-center gap-1 rounded-control bg-brand-soft text-xs font-semibold text-brand hover:bg-brand/10">
                        <x-icon name="phone" class="size-5" /> {{ __('Ligar') }}
                    </a>
                    <a href="{{ $quoteUrl }}" class="flex min-h-16 flex-col items-center justify-center gap-1 rounded-control bg-brand-soft text-xs font-semibold text-brand hover:bg-brand/10" data-atalho="orcamento">
                        <x-icon name="document" class="size-5" /> {{ __('Orçamento') }}
                    </a>
                </div>
            </x-card>

            <x-card>
                <h2 class="text-sm font-semibold tracking-wide text-muted uppercase">{{ __('Contato') }}</h2>
                <dl class="mt-3 space-y-3 text-sm">
                    <div class="flex gap-3">
                        <x-icon name="phone" class="mt-0.5 size-5 shrink-0 text-muted" />
                        <div>
                            <dt class="text-xs text-muted">WhatsApp</dt>
                            <dd class="font-medium text-ink">{{ $client['phone'] }}</dd>
                        </div>
                    </div>
                    <div class="flex gap-3">
                        <x-icon name="envelope" class="mt-0.5 size-5 shrink-0 text-muted" />
                        <div class="min-w-0">
                            <dt class="text-xs text-muted">{{ __('E-mail') }}</dt>
                            <dd class="truncate font-medium text-ink">{{ $client['email'] ?? __('Não informado') }}</dd>
                            @if ($client['email'])
                                @include('partials.assistant-note', ['mark' => $assistantMarks['email'] ?? null])
                            @endif
                        </div>
                    </div>
                </dl>

                <h2 class="mt-5 text-sm font-semibold tracking-wide text-muted uppercase">{{ __('Endereços') }}</h2>
                @if ($fullAddress === '' && empty($client['other_addresses']))
                    <p class="mt-2 text-sm text-muted">{{ __('Nenhum endereço ainda.') }} <a href="{{ route('clientes.edit', $client['id']) }}" class="font-semibold text-brand underline">{{ __('Adicionar') }}</a></p>
                @else
                    <ul class="mt-3 space-y-3 text-sm">
                        @if ($fullAddress !== '')
                            <li class="flex gap-3">
                                <x-icon name="map-pin" class="mt-0.5 size-5 shrink-0 text-muted" />
                                <div>
                                    <p class="text-xs text-muted">{{ __('Principal') }}</p>
                                    <p class="font-medium text-ink">{{ $fullAddress }}</p>
                                    @include('partials.assistant-note', ['mark' => $assistantMarks['address'] ?? $assistantMarks['neighborhood'] ?? $assistantMarks['city'] ?? null])
                                </div>
                            </li>
                        @endif
                        @foreach ($client['other_addresses'] ?? [] as $otherAddress)
                            <li class="flex gap-3" wire:key="endereco-{{ $loop->index }}">
                                <x-icon name="map-pin" class="mt-0.5 size-5 shrink-0 text-muted" />
                                <div>
                                    <p class="text-xs text-muted">{{ $otherAddress['label'] ?: __('Outro endereço') }}</p>
                                    <p class="font-medium text-ink">{{ \App\Support\Demo\ClientRepository::fullAddress($otherAddress) }}</p>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif

                @if ($client['notes'])
                    <h2 class="mt-5 text-sm font-semibold tracking-wide text-muted uppercase">{{ __('Anotações') }}</h2>
                    <p class="mt-2 text-sm whitespace-pre-line text-ink">{{ $client['notes'] }}</p>
                @endif
            </x-card>

            <x-card>
                <label for="situacao-cliente" class="text-sm font-semibold tracking-wide text-muted uppercase">{{ __('Situação') }}</label>
                <div class="relative mt-2">
                    <select
                        id="situacao-cliente"
                        x-on:change="$wire.setStatus($event.target.value)"
                        class="block min-h-11 w-full appearance-none rounded-control border border-line bg-surface pr-10 pl-3.5 text-base text-ink focus:border-brand focus:ring-2 focus:ring-brand/15 focus:outline-none"
                    >
                        @foreach (\App\Support\Demo\ClientRepository::STATUSES as $status)
                            <option value="{{ $status }}" @selected($status === $client['status'])>{{ __($status) }}</option>
                        @endforeach
                    </select>
                    <x-icon name="chevron-down" class="pointer-events-none absolute top-1/2 right-3 size-5 -translate-y-1/2 text-muted" />
                </div>
                <p class="mt-2 text-xs text-muted">{{ __('Cliente desde :date.', ['date' => \App\Support\Formatter::date($client['created_at'])]) }}</p>
            </x-card>
        </div>

        {{-- Coluna: movimento --}}
        <div class="min-w-0 space-y-4">
            @if ($this->upcomingAppointments->isNotEmpty())
                <div class="rounded-card border border-info/20 bg-info-soft p-4 lg:p-5">
                    <h2 class="flex items-center gap-2 text-sm font-semibold text-ink"><x-icon name="calendar" class="size-5 text-info" /> {{ __('Próximo compromisso') }}</h2>
                    @foreach ($this->upcomingAppointments as $appointment)
                        <a href="{{ route('agenda.index', ['dia' => $appointment['starts_at']->toDateString()]) }}" class="mt-2 block rounded-control bg-surface p-3 hover:shadow-card" wire:key="compromisso-{{ $appointment['id'] }}">
                            <p class="font-semibold text-ink">{{ $appointment['service'] }}</p>
                            <p class="text-sm text-muted">{{ ucfirst(\App\Support\Formatter::weekday($appointment['starts_at'])) }}, {{ \App\Support\Formatter::dateTime($appointment['starts_at']) }} · {{ $appointment['address'] }}</p>
                        </a>
                    @endforeach
                </div>
            @endif

            {{-- Conversas --}}
            <section aria-labelledby="titulo-conversas">
                <h2 id="titulo-conversas" class="mb-2 text-base font-semibold text-ink">{{ __('Conversas') }}</h2>
                @if ($this->conversations->isEmpty())
                    <x-card class="text-sm text-muted">{{ __('Nenhuma conversa pelo WhatsApp ainda.') }}</x-card>
                @else
                    <x-card :padding="false" class="overflow-hidden">
                        <ul class="divide-y divide-line">
                            @foreach ($this->conversations as $conversation)
                                @php($lastMessage = $conversationRepository->lastMessage($conversation))
                                <li wire:key="conversa-{{ $conversation['id'] }}">
                                    <x-list-item
                                        :href="route('mensagens.show', $conversation['id'])"
                                        icon="whatsapp"
                                        title="WhatsApp"
                                        :subtitle="($lastMessage['from'] !== 'client' ? __('Você').': ' : '').$lastMessage['body']"
                                        :meta="\App\Support\Formatter::relative($lastMessage['sent_at'])"
                                        :count="$conversation['unread'] ?: null"
                                        data-conversa="{{ $conversation['id'] }}"
                                        chevron
                                    >
                                        @if ($conversation['needs_human'])
                                            <x-badge tone="warning" icon="alert">{{ __('Precisa de você') }}</x-badge>
                                        @elseif ($conversationRepository->pendingSuggestion($conversation))
                                            <x-badge tone="neutral" icon="sparkles">{{ __('Sugestão pronta') }}</x-badge>
                                        @endif
                                    </x-list-item>
                                </li>
                            @endforeach
                        </ul>
                    </x-card>
                @endif
            </section>

            {{-- Orçamentos --}}
            <section aria-labelledby="titulo-orcamentos">
                <div class="mb-2 flex items-center justify-between gap-2">
                    <h2 id="titulo-orcamentos" class="text-base font-semibold text-ink">{{ __('Orçamentos') }}</h2>
                    <a href="{{ $quoteUrl }}" class="inline-flex min-h-9 items-center gap-1 text-sm font-semibold text-brand hover:underline"><x-icon name="plus" class="size-4" /> {{ __('Criar orçamento') }}</a>
                </div>
                @if ($this->quotes->isEmpty())
                    <x-card class="text-sm text-muted">{{ __('Nenhum orçamento para este cliente.') }}</x-card>
                @else
                    <x-card :padding="false" class="overflow-hidden">
                        <ul class="divide-y divide-line">
                            @foreach ($this->quotes as $quote)
                                <li wire:key="orcamento-{{ $quote['id'] }}">
                                    <x-list-item
                                        :href="route('orcamentos.show', $quote['id'])"
                                        icon="document"
                                        :title="\App\Support\Formatter::money($quote['total'])"
                                        :subtitle="collect($quote['items'])->pluck('name')->implode(', ')"
                                        :meta="\App\Support\Formatter::date($quote['created_at'])"
                                        data-orcamento="{{ $quote['id'] }}"
                                    >
                                        <x-badge>{{ __($quote['status']) }}</x-badge>
                                    </x-list-item>
                                </li>
                            @endforeach
                        </ul>
                    </x-card>
                @endif
            </section>

            {{-- Serviços --}}
            <section aria-labelledby="titulo-servicos">
                <div class="mb-2 flex items-center justify-between gap-2">
                    <h2 id="titulo-servicos" class="text-base font-semibold text-ink">{{ __('Serviços') }}</h2>
                    <a href="{{ route('ordens-de-servico.create', ['cliente' => $client['id']]) }}" class="text-sm font-semibold text-brand underline" data-nova-ordem>{{ __('Nova ordem de serviço') }}</a>
                </div>
                @if ($this->serviceOrders->isEmpty())
                    <x-card class="text-sm text-muted">{{ __('Nenhum serviço feito ou agendado ainda.') }}</x-card>
                @else
                    <x-card :padding="false" class="overflow-hidden">
                        <ul class="divide-y divide-line">
                            @foreach ($this->serviceOrders as $order)
                                <li wire:key="servico-{{ $order['id'] }}">
                                    <x-list-item
                                        :href="route('ordens-de-servico.show', $order['id'])"
                                        icon="wrench"
                                        :title="$order['service']"
                                        :subtitle="($order['scheduled_at'] ? \App\Support\Formatter::dateTime($order['scheduled_at']) : __('Sem data')).' · '.\App\Support\Formatter::money($order['total'])"
                                        data-servico="{{ $order['id'] }}"
                                    >
                                        <x-badge>{{ __($order['status']) }}</x-badge>
                                    </x-list-item>
                                </li>
                            @endforeach
                        </ul>
                    </x-card>
                @endif
            </section>

            {{-- Histórico --}}
            <section aria-labelledby="titulo-historico">
                <h2 id="titulo-historico" class="mb-2 text-base font-semibold text-ink">{{ __('Histórico') }}</h2>
                <x-card>
                    <ol class="relative space-y-5 before:absolute before:top-2 before:bottom-2 before:left-[1.125rem] before:w-px before:bg-line">
                        @foreach ($this->timeline as $event)
                            <li class="relative flex gap-3" wire:key="evento-{{ $loop->index }}" data-evento>
                                <span class="relative z-10 grid size-9 shrink-0 place-items-center rounded-full bg-brand-soft text-brand ring-4 ring-surface">
                                    <x-icon :name="$event['icon']" class="size-4" />
                                </span>
                                <div class="min-w-0 flex-1 pt-1">
                                    <p class="flex flex-wrap items-baseline justify-between gap-x-2 text-sm">
                                        @if ($event['url'])
                                            <a href="{{ $event['url'] }}" class="font-semibold text-ink hover:underline">{{ $event['title'] }}</a>
                                        @else
                                            <span class="font-semibold text-ink">{{ $event['title'] }}</span>
                                        @endif
                                        <span class="text-xs text-muted">{{ \App\Support\Formatter::dateTime($event['date']) }}</span>
                                    </p>
                                    @if ($event['description'])
                                        <p class="mt-0.5 line-clamp-2 text-sm text-muted">{{ $event['description'] }}</p>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ol>
                </x-card>
            </section>
        </div>
    </div>
</div>
