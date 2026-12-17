<?php

use App\Support\Demo\ClientRepository;
use App\Support\Demo\ConversationRepository;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Vitrine interna dos componentes da interface (somente ambiente local).
 */
new #[Title('Componentes')] class extends Component
{
    public string $tab = 'servicos';

    public string $micState = 'idle';

    public string $serviceName = '';

    public string $priceType = '';

    public string $description = '';

    public ?string $feedback = null;

    public function selectTab(string $tab): void
    {
        $this->tab = in_array($tab, ['servicos', 'produtos'], true) ? $tab : 'servicos';
    }

    /**
     * Avança o estado do microfone: pronto → gravando → processando → pronto.
     */
    public function toggleMic(): void
    {
        $this->micState = match ($this->micState) {
            'idle' => 'recording',
            'recording' => 'processing',
            default => 'idle',
        };
    }

    public function save(): void
    {
        $this->validate([
            'serviceName' => ['required', 'string', 'min:3', 'max:80'],
            'priceType' => ['required', 'in:fixo,a_partir_de,sob_avaliacao'],
            'description' => ['nullable', 'string', 'max:500'],
        ], attributes: [
            'serviceName' => 'nome do serviço',
            'priceType' => 'tipo de preço',
            'description' => 'descrição',
        ]);

        $this->feedback = 'Serviço "'.$this->serviceName.'" salvo.';
        $this->reset('serviceName', 'priceType', 'description');
    }

    public function removeItem(): void
    {
        $this->feedback = 'Item removido.';
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function clients(): Collection
    {
        return app(ClientRepository::class)->all()->take(3);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function conversations(): Collection
    {
        return app(ConversationRepository::class)->latest()->take(3);
    }
};
?>

@php
    $conversationRepository = app(\App\Support\Demo\ConversationRepository::class);
    $tokens = ['brand', 'background', 'surface', 'muted', 'line', 'success', 'warning', 'danger', 'info'];
    $swatchClasses = [
        'brand' => 'bg-brand', 'background' => 'bg-background', 'surface' => 'bg-surface', 'muted' => 'bg-muted', 'line' => 'bg-line',
        'success' => 'bg-success', 'warning' => 'bg-warning', 'danger' => 'bg-danger', 'info' => 'bg-info',
    ];
@endphp

<div class="flex flex-col gap-8 pb-8">
    <x-page-header title="Componentes" subtitle="Vitrine interna da interface" :back="route('inicio')">
        <x-slot:actions>
            <button type="button" class="grid size-11 place-items-center rounded-full text-brand hover:bg-brand-soft" aria-label="Buscar">
                <x-icon name="search" />
            </button>
        </x-slot:actions>
    </x-page-header>

    @if ($feedback)
        <div class="flex items-center gap-2 rounded-card bg-success-soft px-4 py-3 text-sm font-medium text-success" role="status">
            <x-icon name="check-circle" class="size-5" />
            {{ $feedback }}
        </div>
    @endif

    <section class="flex flex-col gap-3" aria-labelledby="ui-cores">
        <h2 id="ui-cores" class="text-lg font-bold">Cores e marca</h2>
        <x-card class="flex flex-col gap-4">
            <div class="flex flex-wrap items-center gap-6">
                <x-logo />
                <span class="rounded-control bg-brand p-3"><x-logo inverted /></span>
                <x-logo :show-name="false" />
            </div>
            <div class="grid grid-cols-3 gap-3 sm:grid-cols-5 lg:grid-cols-9">
                @foreach ($tokens as $token)
                    <div class="flex flex-col gap-1.5">
                        <span class="h-12 rounded-control border border-line {{ $swatchClasses[$token] }}"></span>
                        <span class="text-xs text-muted">{{ $token }}</span>
                    </div>
                @endforeach
            </div>
        </x-card>
    </section>

    <section class="flex flex-col gap-3" aria-labelledby="ui-botoes">
        <h2 id="ui-botoes" class="text-lg font-bold">Botões</h2>
        <x-card class="flex flex-col gap-4">
            <div class="flex flex-wrap gap-2">
                <x-button icon="plus">Primário</x-button>
                <x-button variant="secondary">Secundário</x-button>
                <x-button variant="ghost">Ghost</x-button>
                <x-button variant="danger" icon="trash">Perigo</x-button>
                <x-button variant="success" icon="whatsapp">Enviar pelo WhatsApp</x-button>
                <x-button variant="dashed" icon="plus">Adicionar item</x-button>
                <x-button disabled>Desativado</x-button>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <x-button size="sm">Pequeno</x-button>
                <x-button>Médio</x-button>
                <x-button size="lg" icon-right="arrow-right">Grande</x-button>
            </div>
            <x-button block size="lg">Ação principal da tela</x-button>
        </x-card>
    </section>

    <section class="flex flex-col gap-3" aria-labelledby="ui-badges">
        <h2 id="ui-badges" class="text-lg font-bold">Selos de situação</h2>
        <x-card class="flex flex-wrap gap-2">
            <x-badge>Ativo</x-badge>
            <x-badge>Rascunho</x-badge>
            <x-badge>Enviado</x-badge>
            <x-badge>Aguardando</x-badge>
            <x-badge>Aprovado</x-badge>
            <x-badge>Recusado</x-badge>
            <x-badge>Em andamento</x-badge>
            <x-badge>Concluído</x-badge>
            <x-badge tone="brand" icon="sparkles">Sugestão da IA</x-badge>
            <x-badge tone="warning" icon="alert">Precisa de atenção</x-badge>
        </x-card>
    </section>

    <section class="grid gap-6 lg:grid-cols-2">
        <div class="flex flex-col gap-3" aria-labelledby="ui-formulario">
            <h2 id="ui-formulario" class="text-lg font-bold">Formulário</h2>
            <x-card>
                <form wire:submit="save" class="flex flex-col gap-4" novalidate>
                    <x-input label="Nome do serviço" wire:model="serviceName" placeholder="Ex.: Instalação de ar-condicionado" required />
                    <x-select
                        label="Tipo de preço"
                        wire:model="priceType"
                        placeholder="Escolha uma opção"
                        :options="['fixo' => 'Preço fixo', 'a_partir_de' => 'A partir de', 'sob_avaliacao' => 'Sob avaliação']"
                        required
                    />
                    <x-textarea label="Descrição" wire:model="description" hint="Opcional. Conte o que está incluso." placeholder="Instalação de aparelhos split..." />
                    <x-input label="Buscar" icon="search" type="search" placeholder="Buscar serviço..." />
                    <x-button type="submit" block>Salvar</x-button>
                </form>
            </x-card>
        </div>

        <div class="flex flex-col gap-3" aria-labelledby="ui-microfone">
            <h2 id="ui-microfone" class="text-lg font-bold">Microfone</h2>
            <x-card class="flex flex-1 flex-col items-center justify-center gap-4 py-8">
                <x-mic-button :state="$micState" wire:click="toggleMic" />
                <p class="text-center text-xs text-muted">Toque para alternar: pronto → ouvindo → processando.</p>
            </x-card>
        </div>
    </section>

    <section class="flex flex-col gap-3" aria-labelledby="ui-abas">
        <h2 id="ui-abas" class="text-lg font-bold">Abas</h2>
        <x-tabs label="Tipo de cadastro">
            <x-tabs.item :active="$tab === 'servicos'" wire:click="selectTab('servicos')" :count="12">Serviços</x-tabs.item>
            <x-tabs.item :active="$tab === 'produtos'" wire:click="selectTab('produtos')" :count="5">Produtos</x-tabs.item>
        </x-tabs>
        <p class="text-sm text-muted">Aba selecionada: <strong class="text-ink">{{ $tab === 'servicos' ? 'Serviços' : 'Produtos' }}</strong></p>
    </section>

    <section class="flex flex-col gap-3" aria-labelledby="ui-lista">
        <h2 id="ui-lista" class="text-lg font-bold">Itens de lista (dados fictícios)</h2>
        <div class="grid gap-4 lg:grid-cols-2">
            <x-card :padding="false" class="divide-y divide-line overflow-hidden">
                @foreach ($this->conversations as $conversation)
                    @php($lastMessage = $conversationRepository->lastMessage($conversation))
                    <x-list-item
                        wire:key="conversa-{{ $conversation['id'] }}"
                        :avatar="$conversation['contact_name']"
                        :title="$conversation['contact_name']"
                        :subtitle="$lastMessage['body']"
                        :meta="\App\Support\Formatter::relative($lastMessage['sent_at'])"
                        :count="$conversation['unread']"
                        href="#"
                    >
                        @if ($conversation['is_new_contact'])
                            <x-badge>Novo contato</x-badge>
                        @endif
                    </x-list-item>
                @endforeach
            </x-card>
            <x-card :padding="false" class="divide-y divide-line overflow-hidden">
                @foreach ($this->clients as $client)
                    <x-list-item
                        wire:key="cliente-{{ $client['id'] }}"
                        icon="user"
                        :title="$client['name']"
                        :subtitle="$client['phone'].' · '.$client['address']"
                        href="#"
                        chevron
                    >
                        <x-badge>{{ $client['status'] }}</x-badge>
                    </x-list-item>
                @endforeach
            </x-card>
        </div>
    </section>

    <section class="grid gap-6 lg:grid-cols-2">
        <div class="flex flex-col gap-3" aria-labelledby="ui-modal">
            <h2 id="ui-modal" class="text-lg font-bold">Modal de confirmação</h2>
            <x-card class="flex flex-col gap-3">
                <p class="text-sm text-muted">Ações importantes pedem confirmação antes.</p>
                <x-button variant="danger" icon="trash" x-on:click="$dispatch('open-modal', 'remover-item')">Remover item</x-button>
            </x-card>
        </div>

        <div class="flex flex-col gap-3" aria-labelledby="ui-vazio">
            <h2 id="ui-vazio" class="text-lg font-bold">Estado vazio</h2>
            <x-empty-state icon="calendar" title="Nenhum compromisso hoje" description="Quando você agendar um serviço, ele aparece aqui.">
                <x-button icon="plus">Agendar serviço</x-button>
            </x-empty-state>
        </div>
    </section>

    <section class="flex flex-col gap-3" aria-labelledby="ui-formatos">
        <h2 id="ui-formatos" class="text-lg font-bold">Formatos</h2>
        <x-card class="grid gap-2 text-sm sm:grid-cols-2">
            <p>Valor: <strong>{{ \App\Support\Formatter::money(2450) }}</strong></p>
            <p>Data: <strong>{{ \App\Support\Formatter::date(now()) }}</strong></p>
            <p>Data e hora: <strong>{{ \App\Support\Formatter::dateTime(now()->setTime(8, 0)) }}</strong></p>
            <p>Por extenso: <strong>{{ \App\Support\Formatter::weekday(now()) }}, {{ \App\Support\Formatter::longDate(now()) }}</strong></p>
        </x-card>
    </section>

    <section class="flex flex-col gap-3" aria-labelledby="ui-icones">
        <h2 id="ui-icones" class="text-lg font-bold">Ícones</h2>
        <x-card class="grid grid-cols-4 gap-4 sm:grid-cols-6 lg:grid-cols-10">
            @foreach (\App\Support\Icons::names() as $iconName)
                <div class="flex flex-col items-center gap-1 text-center">
                    <x-icon :name="$iconName" class="size-6 text-brand" />
                    <span class="text-[10px] break-all text-muted">{{ $iconName }}</span>
                </div>
            @endforeach
        </x-card>
    </section>

    <x-modal
        name="remover-item"
        title="Remover este item?"
        description="O item sai do orçamento. Você pode adicioná-lo de novo depois."
        confirm-label="Remover"
        confirm-action="removeItem"
        variant="danger"
        icon="trash"
    />
</div>
