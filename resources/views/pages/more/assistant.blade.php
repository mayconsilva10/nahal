<?php

use App\Support\ConversationInbox;
use App\Support\Demo\AssistantSettingsRepository;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Como o assistente trabalha (§9.2 e §9.3): modo de autonomia e permissões, com explicações simples.
 *
 * Modo Assistente = sugere e o prestador envia; Copiloto = resposta automática (organizations.auto_reply),
 * só com o WhatsApp conectado; Autônomo = em breve. Toda mudança pede confirmação.
 */
new #[Title('Como o assistente trabalha')] class extends Component
{
    public const MODE_ASSISTANT = 'assistant';

    public const MODE_COPILOT = 'copilot';

    /**
     * Mudança esperando confirmação: ['type' => 'mode'|'permission', 'key' => modo ou permissão, 'value' => bool].
     *
     * @var array{type: string, key: string, value: bool}|null
     */
    public ?array $pending = null;

    public ?string $notice = null;

    #[Computed]
    public function mode(): string
    {
        return app(ConversationInbox::class)->autoReplyEnabled() ? self::MODE_COPILOT : self::MODE_ASSISTANT;
    }

    /**
     * O Copiloto responde pelo WhatsApp: só existe com um número conectado.
     */
    #[Computed]
    public function canUseCopilot(): bool
    {
        return app(ConversationInbox::class)->isLive();
    }

    /**
     * @return array<string, bool>
     */
    #[Computed]
    public function permissions(): array
    {
        return app(AssistantSettingsRepository::class)->permissions();
    }

    /**
     * Título e explicação da mudança que está esperando confirmação.
     *
     * @return array{title: string, description: string, confirm: string}
     */
    #[Computed]
    public function confirmation(): array
    {
        if ($this->pending === null) {
            return ['title' => '', 'description' => '', 'confirm' => __('Confirmar')];
        }

        if ($this->pending['type'] === 'mode') {
            return $this->pending['key'] === self::MODE_COPILOT
                ? [
                    'title' => __('Deixar o assistente responder sozinho?'),
                    'description' => __('Ele vai responder seus clientes na hora, sem você revisar, usando só o que você ensinou. Desconto, reclamação, horário marcado e o que ele não souber continuam com você.'),
                    'confirm' => __('Sim, pode responder'),
                ]
                : [
                    'title' => __('Voltar a revisar as respostas?'),
                    'description' => __('O assistente só vai escrever a resposta. Você confere e decide se envia.'),
                    'confirm' => __('Sim, eu reviso'),
                ];
        }

        $label = __(AssistantSettingsRepository::PERMISSIONS[$this->pending['key']]['label'] ?? '');

        return $this->pending['value']
            ? [
                'title' => __('Deixar ele :action?', ['action' => $this->lowerFirst($label)]),
                'description' => __('O assistente vai poder fazer isso nas conversas, sempre com o que você ensinou.'),
                'confirm' => __('Sim, pode'),
            ]
            : [
                'title' => __('Não deixar ele :action?', ['action' => $this->lowerFirst($label)]),
                'description' => __('Quando a conversa precisar disso, ele avisa o cliente que vai confirmar e chama você.'),
                'confirm' => __('Sim, não pode'),
            ];
    }

    public function chooseMode(string $mode): void
    {
        if (! in_array($mode, [self::MODE_ASSISTANT, self::MODE_COPILOT], true) || $mode === $this->mode) {
            return;
        }

        if ($mode === self::MODE_COPILOT && ! $this->canUseCopilot) {
            return;
        }

        $this->ask(['type' => 'mode', 'key' => $mode, 'value' => true]);
    }

    public function togglePermission(string $key): void
    {
        if (! array_key_exists($key, $this->permissions)) {
            return;
        }

        $this->ask(['type' => 'permission', 'key' => $key, 'value' => ! $this->permissions[$key]]);
    }

    /**
     * Aplica a mudança confirmada no modal.
     */
    public function confirm(ConversationInbox $inbox, AssistantSettingsRepository $settings): void
    {
        if ($this->pending === null) {
            return;
        }

        if ($this->pending['type'] === 'mode') {
            $inbox->setAutoReply($this->pending['key'] === self::MODE_COPILOT);
            $this->notice = $this->pending['key'] === self::MODE_COPILOT
                ? __('Pronto! Agora ele responde sozinho o que já sabe.')
                : __('Pronto! Agora ele só escreve e você decide se envia.');
        } else {
            $settings->setPermission($this->pending['key'], $this->pending['value']);
            $this->notice = __('Pronto, mudança salva.');
        }

        $this->pending = null;
        unset($this->mode, $this->permissions);
        $this->dispatch('close-modal', name: 'confirmar-mudanca');
    }

    public function cancel(): void
    {
        $this->pending = null;
    }

    /**
     * @param  array{type: string, key: string, value: bool}  $change
     */
    private function ask(array $change): void
    {
        $this->pending = $change;
        $this->notice = null;
        $this->dispatch('open-modal', name: 'confirmar-mudanca');
    }

    private function lowerFirst(string $text): string
    {
        return mb_strtolower(mb_substr($text, 0, 1)).mb_substr($text, 1);
    }
};
?>

<div class="mx-auto w-full max-w-2xl pb-8">
    <x-page-header :title="__('Como o assistente trabalha')" :subtitle="__('Você decide o que ele pode fazer sozinho')" :back="route('mais')" />

    @if ($notice)
        <div class="mb-4 flex items-start gap-3 rounded-card bg-success-soft p-4 text-sm font-semibold text-ink" role="status">
            <x-icon name="check-circle" class="size-5 shrink-0 text-success" />
            <p>{{ $notice }}</p>
        </div>
    @endif

    {{-- Modo --}}
    <section aria-labelledby="modo">
        <h2 id="modo" class="text-lg font-bold text-ink">{{ __('Quem envia as respostas?') }}</h2>
        <div class="mt-3 flex flex-col gap-3" role="radiogroup" aria-labelledby="modo">
            @php
                $modes = [
                    [
                        'key' => $this::MODE_ASSISTANT,
                        'icon' => 'pencil',
                        'title' => __('Você envia'),
                        'name' => __('Modo Assistente'),
                        'description' => __('Ele escreve a resposta e você confere antes de mandar. Bom para começar.'),
                        'available' => true,
                        'note' => __('Recomendado'),
                    ],
                    [
                        'key' => $this::MODE_COPILOT,
                        'icon' => 'chat',
                        'title' => __('Ele responde sozinho'),
                        'name' => __('Modo Copiloto'),
                        'description' => __('Responde na hora o que já sabe. O que for especial, ele passa para você.'),
                        'available' => $this->canUseCopilot,
                        'note' => $this->canUseCopilot ? null : __('Conecte seu WhatsApp para usar'),
                    ],
                ];
            @endphp

            @foreach ($modes as $option)
                @php($selected = $this->mode === $option['key'])
                <button
                    type="button"
                    role="radio"
                    aria-checked="{{ $selected ? 'true' : 'false' }}"
                    wire:click="chooseMode('{{ $option['key'] }}')"
                    @disabled(! $option['available'])
                    @class([
                        'flex items-start gap-4 rounded-card border-2 bg-surface p-4 text-left shadow-card transition-colors',
                        'border-brand' => $selected,
                        'border-transparent hover:border-line' => ! $selected && $option['available'],
                        'cursor-not-allowed border-transparent opacity-60' => ! $option['available'],
                    ])
                >
                    <span @class(['grid size-12 shrink-0 place-items-center rounded-full', 'bg-brand text-white' => $selected, 'bg-brand-soft text-brand' => ! $selected])>
                        <x-icon :name="$option['icon']" />
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="flex flex-wrap items-center gap-2">
                            <span class="text-lg font-bold text-ink">{{ $option['title'] }}</span>
                            @if ($option['note'])
                                <x-badge :tone="$option['available'] ? 'success' : 'neutral'">{{ $option['note'] }}</x-badge>
                            @endif
                        </span>
                        <span class="block text-sm text-muted">{{ $option['description'] }}</span>
                        <span class="mt-1 block text-xs text-muted">{{ $option['name'] }}</span>
                    </span>
                    <span @class(['mt-1 grid size-6 shrink-0 place-items-center rounded-full border-2', 'border-brand bg-brand text-white' => $selected, 'border-line' => ! $selected]) aria-hidden="true">
                        @if ($selected) <x-icon name="check" class="size-4" /> @endif
                    </span>
                </button>
            @endforeach

            <div class="flex items-start gap-4 rounded-card border-2 border-dashed border-line p-4 opacity-70" aria-disabled="true">
                <span class="grid size-12 shrink-0 place-items-center rounded-full bg-brand-soft text-brand"><x-icon name="bolt" /></span>
                <span class="min-w-0 flex-1">
                    <span class="flex flex-wrap items-center gap-2">
                        <span class="text-lg font-bold text-ink">{{ __('Ele cuida de tudo') }}</span>
                        <x-badge>{{ __('Em breve') }}</x-badge>
                    </span>
                    <span class="block text-sm text-muted">{{ __('Conduz o atendimento inteiro dentro das suas regras.') }}</span>
                    <span class="mt-1 block text-xs text-muted">{{ __('Modo Autônomo') }}</span>
                </span>
            </div>
        </div>
    </section>

    {{-- Permissões --}}
    <section class="mt-8" aria-labelledby="pode-fazer">
        <h2 id="pode-fazer" class="text-lg font-bold text-ink">{{ __('O que ele pode fazer') }}</h2>
        <p class="mt-1 text-sm text-muted">{{ __('Toque para ligar ou desligar. O que estiver desligado, ele passa para você.') }}</p>

        <x-card :padding="false" class="mt-3 divide-y divide-line">
            @foreach (\App\Support\Demo\AssistantSettingsRepository::PERMISSIONS as $key => $permission)
                @php($allowed = $this->permissions[$key])
                <button
                    type="button"
                    role="switch"
                    aria-checked="{{ $allowed ? 'true' : 'false' }}"
                    wire:click="togglePermission('{{ $key }}')"
                    wire:key="permissao-{{ $key }}"
                    class="flex min-h-16 w-full items-center gap-4 p-4 text-left hover:bg-background"
                >
                    <span class="min-w-0 flex-1">
                        <span class="block font-semibold text-ink">{{ __($permission['label']) }}</span>
                        <span class="block text-sm text-muted">{{ __($permission['description']) }}</span>
                    </span>
                    <span class="relative inline-flex shrink-0" aria-hidden="true">
                        <span @class(['h-7 w-12 rounded-full transition-colors', 'bg-success' => $allowed, 'bg-line' => ! $allowed])></span>
                        <span @class(['absolute top-1 left-1 size-5 rounded-full bg-white shadow-card transition-transform', 'translate-x-5' => $allowed])></span>
                    </span>
                </button>
            @endforeach
            <div class="flex min-h-16 items-center gap-4 p-4">
                <span class="min-w-0 flex-1">
                    <span class="block font-semibold text-ink">{{ __('Chamar você quando precisar') }}</span>
                    <span class="block text-sm text-muted">{{ __('Sempre ligado, para nenhum cliente ficar sem resposta.') }}</span>
                </span>
                <x-icon name="lock" class="size-5 text-muted" />
            </div>
        </x-card>
    </section>

    {{-- Só o prestador decide --}}
    <section class="mt-8" aria-labelledby="so-voce">
        <h2 id="so-voce" class="flex items-center gap-2 text-lg font-bold text-ink">
            <x-icon name="lock" class="size-5" />
            {{ __('Só você decide') }}
        </h2>
        <p class="mt-1 text-sm text-muted">{{ __('Nesses casos ele avisa o cliente que vai confirmar e chama você. Sempre.') }}</p>
        <x-card class="mt-3">
            <ul class="space-y-3">
                @foreach (\App\Support\Demo\AssistantSettingsRepository::ALWAYS_WITH_PROVIDER as $item)
                    <li class="flex items-center gap-3 text-sm text-ink">
                        <x-icon name="no-symbol" class="size-5 shrink-0 text-danger" />
                        {{ __($item) }}
                    </li>
                @endforeach
            </ul>
        </x-card>
    </section>

    <x-modal
        name="confirmar-mudanca"
        :title="$this->confirmation['title']"
        :description="$this->confirmation['description']"
        :confirm-label="$this->confirmation['confirm']"
        confirm-action="confirm"
        icon="cog"
    />
</div>
