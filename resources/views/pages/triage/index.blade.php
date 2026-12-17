<?php

use App\Support\Demo\TriageScriptRepository;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Ficha de triagem: roteiros com o que o assistente pergunta aos novos clientes pelo WhatsApp
 * e quando o profissional atende ou não. Ligar e desligar vale na hora.
 */
new #[Title('Ficha de triagem')] class extends Component
{
    public ?string $notice = null;

    public function mount(): void
    {
        $this->notice = session('triage_notice');
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function scripts(): Collection
    {
        return app(TriageScriptRepository::class)->all()->sortBy('name')->values();
    }

    public function toggle(int $id, TriageScriptRepository $scripts): void
    {
        $script = $scripts->findOrFail($id);
        $scripts->save(['id' => $id, 'active' => ! $script['active']]);

        $this->notice = $script['active']
            ? __('O assistente parou de usar a ficha “:name”.', ['name' => $script['name']])
            : __('Pronto! O assistente vai usar a ficha “:name”.', ['name' => $script['name']]);
        unset($this->scripts);
    }
};
?>

<div class="mx-auto w-full max-w-2xl pb-8">
    <x-page-header :title="__('Ficha de triagem')" :subtitle="__('O que o assistente pergunta antes de passar o cliente para você')" :back="route('mais')">
        <x-slot:actions>
            <x-button size="sm" icon="plus" :href="route('triagem.create')" class="hidden sm:inline-flex">{{ __('Nova ficha') }}</x-button>
        </x-slot:actions>
    </x-page-header>

    @if ($notice)
        <div class="mb-4 flex items-start gap-3 rounded-card bg-success-soft p-4 text-sm font-semibold text-ink" role="status">
            <x-icon name="check-circle" class="size-5 shrink-0 text-success" />
            <p>{{ $notice }}</p>
        </div>
    @endif

    <x-card>
        <ol class="space-y-3 text-sm text-ink">
            <li class="flex gap-3"><span class="grid size-7 shrink-0 place-items-center rounded-full bg-brand-soft font-bold text-brand">1</span> {{ __('Você diz o que precisa saber do cliente e quando não atende.') }}</li>
            <li class="flex gap-3"><span class="grid size-7 shrink-0 place-items-center rounded-full bg-brand-soft font-bold text-brand">2</span> {{ __('O assistente pergunta pelo WhatsApp, uma coisa por vez, e preenche a ficha.') }}</li>
            <li class="flex gap-3"><span class="grid size-7 shrink-0 place-items-center rounded-full bg-brand-soft font-bold text-brand">3</span> {{ __('Você abre a conversa, vê a ficha pronta e decide se vai atender.') }}</li>
        </ol>
    </x-card>

    <section class="mt-6" aria-labelledby="suas-fichas">
        <h2 id="suas-fichas" class="mb-2 text-sm font-semibold text-muted">{{ __('Suas fichas') }}</h2>

        @if ($this->scripts->isEmpty())
            <x-empty-state icon="clipboard-check" :title="__('Nenhuma ficha ainda')" :description="__('Crie a primeira falando do seu jeito ou comece com um modelo pronto.')">
                <x-button icon="plus" :href="route('triagem.create')">{{ __('Criar minha ficha') }}</x-button>
            </x-empty-state>
        @else
            <x-card :padding="false" class="divide-y divide-line">
                @foreach ($this->scripts as $script)
                    <div class="flex min-h-16 items-center gap-3 p-4" wire:key="ficha-{{ $script['id'] }}" data-ficha-roteiro="{{ $script['id'] }}">
                        <a href="{{ route('triagem.edit', $script['id']) }}" class="min-w-0 flex-1">
                            <span class="block truncate font-semibold text-ink">{{ $script['name'] }}</span>
                            <span class="block truncate text-sm text-muted">{{ trans_choice(':count pergunta|:count perguntas', count($script['fields'])) }} · {{ collect($script['fields'])->pluck('label')->take(3)->implode(', ') }}</span>
                        </a>
                        <button
                            type="button"
                            role="switch"
                            aria-checked="{{ $script['active'] ? 'true' : 'false' }}"
                            aria-label="{{ $script['active'] ? __('Desligar a ficha :name', ['name' => $script['name']]) : __('Ligar a ficha :name', ['name' => $script['name']]) }}"
                            wire:click="toggle({{ $script['id'] }})"
                            class="relative inline-flex min-h-11 shrink-0 items-center"
                        >
                            <span @class(['h-7 w-12 rounded-full transition-colors', 'bg-success' => $script['active'], 'bg-line' => ! $script['active']])></span>
                            <span @class(['absolute top-3 left-1 size-5 rounded-full bg-white shadow-card transition-transform', 'translate-x-5' => $script['active']])></span>
                        </button>
                    </div>
                @endforeach
            </x-card>
            <p class="mt-2 text-sm text-muted">{{ __('Fichas desligadas ficam guardadas, mas o assistente não pergunta.') }}</p>

            <x-button icon="plus" :href="route('triagem.create')" block class="mt-4 sm:hidden">{{ __('Nova ficha') }}</x-button>
        @endif
    </section>
</div>
