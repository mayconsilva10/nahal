<?php

use App\Enums\TriageFieldType;
use App\Support\Ai\TriageScriptBuilder;
use App\Support\Demo\BusinessRepository;
use App\Support\Demo\TriageScriptRepository;
use App\Support\Triage\TriageFields;
use App\Support\Triage\TriageTemplates;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Criar ou editar uma ficha de triagem.
 *
 * Criar: o profissional fala ou escreve do jeito dele (a IA monta a proposta), escolhe um modelo pronto ou monta do zero.
 * Depois confere as perguntas, quando atende e quando não atende, e salva. Nada é salvo sem ele tocar em "Salvar".
 */
new #[Title('Ficha de triagem')] class extends Component
{
    private const MAX_AUDIO_LENGTH = 6_000_000;

    public ?int $scriptId = null;

    /** start (escolher como começar) | edit (conferir e salvar) */
    public string $step = 'start';

    public string $description = '';

    /** idle | recording | processing */
    public string $micState = 'idle';

    /** denied | failed */
    public ?string $micError = null;

    public ?string $buildError = null;

    public string $name = '';

    /**
     * @var list<array{key: string, label: string, type: string, required: bool, options_text: string}>
     */
    public array $fields = [];

    public string $acceptWhen = '';

    public string $rejectWhen = '';

    public bool $active = true;

    public function mount(?int $script = null): void
    {
        if ($script === null) {
            return;
        }

        $record = app(TriageScriptRepository::class)->findOrFail($script);
        $this->scriptId = $script;
        $this->fill([
            'name' => $record['name'],
            'acceptWhen' => (string) ($record['accept_when'] ?? ''),
            'rejectWhen' => (string) ($record['reject_when'] ?? ''),
            'active' => (bool) $record['active'],
        ]);
        $this->loadFields($record['fields']);
        $this->step = 'edit';
    }

    #[Computed]
    public function usesAi(): bool
    {
        return app(TriageScriptBuilder::class)->isEnabled();
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    #[Computed]
    public function templates(): array
    {
        return TriageTemplates::all(app(BusinessRepository::class)->profile()['activity'] ?? null);
    }

    public function startRecording(): void
    {
        $this->micError = null;
        $this->micState = 'recording';
    }

    public function stopRecording(): void
    {
        if ($this->micState === 'recording') {
            $this->micState = 'processing';
        }
    }

    public function receiveAudio(string $audio, string $mimeType, TriageScriptBuilder $builder): void
    {
        $content = strlen($audio) <= self::MAX_AUDIO_LENGTH ? base64_decode($audio, true) : false;
        $text = $content !== false && $content !== '' ? $builder->transcribe($content, $mimeType) : null;

        if ($text === null) {
            $this->recordingFailed();

            return;
        }

        $this->micState = 'idle';
        $this->description = trim($this->description.' '.$text);
    }

    public function microphoneDenied(): void
    {
        $this->micState = 'idle';
        $this->micError = 'denied';
    }

    public function recordingFailed(): void
    {
        $this->micState = 'idle';
        $this->micError = 'failed';
    }

    /**
     * Monta a proposta de ficha com o que o profissional falou ou escreveu.
     */
    public function build(TriageScriptBuilder $builder, BusinessRepository $business): void
    {
        $this->validate(
            ['description' => ['required', 'string', 'max:1000']],
            [
                'description.required' => __('Conte o que você precisa saber dos clientes.'),
                'description.max' => __('Use até 1.000 caracteres.'),
            ],
        );

        $proposal = $builder->fromDescription($this->description, (string) ($business->profile()['activity'] ?? ''));

        if ($proposal === null) {
            $this->buildError = __('Não consegui montar a ficha agora. Tente explicar de outro jeito, escolha um modelo ou monte do zero.');

            return;
        }

        $this->buildError = null;
        $this->name = $proposal['name'];
        $this->acceptWhen = $proposal['accept_when'];
        $this->rejectWhen = $proposal['reject_when'];
        $this->loadFields($proposal['fields']);
        $this->step = 'edit';
    }

    public function useTemplate(string $key): void
    {
        $template = TriageTemplates::find($key);

        if ($template === null) {
            return;
        }

        $this->name = $template['name'];
        $this->acceptWhen = $template['accept_when'];
        $this->rejectWhen = $template['reject_when'];
        $this->loadFields($template['fields']);
        $this->step = 'edit';
    }

    public function startBlank(): void
    {
        $this->reset('name', 'acceptWhen', 'rejectWhen');
        $this->fields = [];
        $this->addField();
        $this->step = 'edit';
    }

    public function backToStart(): void
    {
        $this->resetValidation();
        $this->step = 'start';
    }

    public function addField(): void
    {
        if (count($this->fields) >= TriageFields::MAX_FIELDS) {
            return;
        }

        $this->fields[] = ['key' => '', 'label' => '', 'type' => TriageFieldType::Text->value, 'required' => true, 'options_text' => ''];
    }

    public function removeField(int $index): void
    {
        unset($this->fields[$index]);
        $this->fields = array_values($this->fields);
        $this->resetValidation();
    }

    public function moveFieldUp(int $index): void
    {
        if ($index < 1 || ! isset($this->fields[$index])) {
            return;
        }

        [$this->fields[$index - 1], $this->fields[$index]] = [$this->fields[$index], $this->fields[$index - 1]];
    }

    public function save(TriageScriptRepository $scripts): void
    {
        $this->validate(
            [
                'name' => ['required', 'string', 'max:80'],
                'fields' => ['required', 'array', 'min:1', 'max:'.TriageFields::MAX_FIELDS],
                'fields.*.label' => ['required', 'string', 'max:80'],
                'fields.*.type' => ['required', Rule::enum(TriageFieldType::class)],
                'fields.*.options_text' => ['nullable', 'string', 'max:300', 'required_if:fields.*.type,'.TriageFieldType::Choice->value],
                'acceptWhen' => ['nullable', 'string', 'max:500'],
                'rejectWhen' => ['nullable', 'string', 'max:500'],
            ],
            [
                'name.required' => __('Dê um nome para a ficha. Ex.: “Ação trabalhista”.'),
                'name.max' => __('Use um nome com até 80 caracteres.'),
                'fields.required' => __('Coloque pelo menos uma pergunta.'),
                'fields.min' => __('Coloque pelo menos uma pergunta.'),
                'fields.max' => __('Use no máximo :max perguntas.', ['max' => TriageFields::MAX_FIELDS]),
                'fields.*.label.required' => __('Escreva o que perguntar.'),
                'fields.*.label.max' => __('Use até 80 caracteres.'),
                'fields.*.options_text.required_if' => __('Escreva as opções separadas por vírgula.'),
                'fields.*.options_text.max' => __('Use até 300 caracteres.'),
                'acceptWhen.max' => __('Use até 500 caracteres.'),
                'rejectWhen.max' => __('Use até 500 caracteres.'),
            ],
        );

        $fields = TriageFields::clean(array_map(fn (array $field): array => [
            'key' => $field['key'],
            'label' => $field['label'],
            'type' => $field['type'],
            'required' => $field['required'],
            'options' => TriageFields::options($field['options_text']),
        ], $this->fields));

        $record = $scripts->save(array_filter([
            'id' => $this->scriptId,
            'name' => trim($this->name),
            'fields' => $fields,
            'accept_when' => trim($this->acceptWhen) ?: null,
            'reject_when' => trim($this->rejectWhen) ?: null,
            'active' => $this->active,
        ], fn (mixed $value, string $key): bool => $key !== 'id' || $value !== null, ARRAY_FILTER_USE_BOTH));

        session()->flash('triage_notice', $this->scriptId === null
            ? __('Ficha “:name” criada. O assistente já vai usar nas próximas conversas.', ['name' => $record['name']])
            : __('Alterações salvas.'));

        $this->redirectRoute('triagem.index');
    }

    public function delete(TriageScriptRepository $scripts): void
    {
        if ($this->scriptId === null) {
            return;
        }

        $scripts->delete($this->scriptId);
        session()->flash('triage_notice', __('Ficha apagada. As fichas já preenchidas nas conversas continuam lá.'));

        $this->redirectRoute('triagem.index');
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     */
    private function loadFields(array $fields): void
    {
        $this->fields = array_map(fn (array $field): array => [
            'key' => (string) ($field['key'] ?? ''),
            'label' => (string) $field['label'],
            'type' => (string) $field['type'],
            'required' => (bool) $field['required'],
            'options_text' => implode(', ', $field['options'] ?? []),
        ], $fields);
    }
};
?>

<div class="mx-auto w-full max-w-2xl pb-8">
    <x-page-header
        :title="$scriptId ? __('Editar ficha') : __('Nova ficha')"
        :subtitle="$step === 'start' ? __('Como você quer começar?') : __('Confira as perguntas e salve')"
        :back="$step === 'edit' && ! $scriptId ? null : route('triagem.index')"
    />

    @if ($step === 'start')
        {{-- Falar ou escrever do seu jeito --}}
        @if ($this->usesAi)
            <x-card>
                <h2 class="text-lg font-bold text-ink">{{ __('Conte do seu jeito') }}</h2>
                <p class="mt-1 text-sm text-muted">{{ __('Diga o que você precisa saber do cliente e quando você não atende. Ex.: “Para ação trabalhista eu preciso do nome, CPF, empresa e quando saiu. Se saiu há mais de 2 anos, não dá.”') }}</p>

                @if ($micError)
                    <div class="mt-4 rounded-card border border-danger/30 bg-danger-soft p-3 text-sm" role="alert">
                        <p class="font-semibold text-ink">{{ $micError === 'denied' ? __('O microfone está bloqueado') : __('Não consegui ouvir') }}</p>
                        <p class="mt-1 text-ink/80">{{ $micError === 'denied' ? __('Toque no cadeado ao lado do endereço do site e permita o microfone. Enquanto isso, você pode escrever.') : __('Fale um pouco mais perto do celular e tente de novo, ou escreva.') }}</p>
                    </div>
                @endif

                <div class="mt-4 flex justify-center">
                    <x-voice-recorder :state="$micState" :real-voice="true" :label="__('Toque e fale')" />
                </div>

                <form wire:submit="build" class="mt-4 space-y-3" novalidate>
                    <x-textarea :label="__('Ou escreva aqui')" wire:model="description" rows="4" :hint="$description !== '' ? __('Confira o texto. Se alguma palavra saiu errada, é só arrumar.') : null" />

                    @if ($buildError)
                        <p class="flex items-start gap-2 rounded-control bg-warning-soft px-3 py-2 text-sm text-ink" role="alert">
                            <x-icon name="alert" class="mt-0.5 size-4 shrink-0 text-warning-strong" />
                            {{ $buildError }}
                        </p>
                    @endif

                    <x-button type="submit" icon="sparkles" block wire:loading.attr="disabled" wire:target="build">
                        <span wire:loading.remove wire:target="build">{{ __('Montar a ficha') }}</span>
                        <span wire:loading wire:target="build">{{ __('Montando...') }}</span>
                    </x-button>
                </form>
            </x-card>
        @endif

        {{-- Modelos prontos --}}
        <section class="mt-6" aria-labelledby="modelos">
            <h2 id="modelos" class="mb-2 text-sm font-semibold text-muted">{{ $this->usesAi ? __('Ou comece com um modelo') : __('Comece com um modelo') }}</h2>
            <x-card :padding="false" class="divide-y divide-line">
                @foreach ($this->templates as $key => $template)
                    <button type="button" wire:click="useTemplate('{{ $key }}')" wire:key="modelo-{{ $key }}" class="flex min-h-16 w-full items-center gap-3 p-4 text-left hover:bg-background" data-modelo="{{ $key }}">
                        <span class="min-w-0 flex-1">
                            <span class="flex flex-wrap items-center gap-2">
                                <span class="font-semibold text-ink">{{ $template['name'] }}</span>
                                @if ($template['suggested'])
                                    <x-badge tone="success">{{ __('Para você') }}</x-badge>
                                @endif
                            </span>
                            <span class="block truncate text-sm text-muted">{{ $template['profession'] }} · {{ collect($template['fields'])->pluck('label')->implode(', ') }}</span>
                        </span>
                        <x-icon name="chevron-right" class="size-5 shrink-0 text-muted" />
                    </button>
                @endforeach
            </x-card>
        </section>

        <x-button variant="ghost" icon="pencil" wire:click="startBlank" block class="mt-4">{{ __('Montar do zero') }}</x-button>
    @else
        <form wire:submit="save" class="space-y-6" novalidate>
            <x-card class="space-y-4">
                <x-input :label="__('Nome da ficha')" wire:model="name" required :hint="__('Para que tipo de atendimento. Ex.: “Ação trabalhista”.')" />
            </x-card>

            {{-- Perguntas --}}
            <section aria-labelledby="perguntas">
                <h2 id="perguntas" class="text-lg font-bold text-ink">{{ __('O que perguntar') }}</h2>
                <p class="mt-1 text-sm text-muted">{{ __('O assistente pergunta nesta ordem, uma coisa por vez.') }}</p>
                @error('fields')
                    <p class="mt-2 text-sm text-danger" role="alert">{{ $message }}</p>
                @enderror

                <ol class="mt-3 space-y-3">
                    @foreach ($fields as $index => $field)
                        <li wire:key="pergunta-{{ $index }}-{{ $field['key'] }}">
                            <x-card class="space-y-3">
                                <div class="flex items-start gap-2">
                                    <span class="mt-9 grid size-7 shrink-0 place-items-center rounded-full bg-brand-soft text-sm font-bold text-brand">{{ $index + 1 }}</span>
                                    <div class="min-w-0 flex-1">
                                        <x-input :label="__('Pergunta :number', ['number' => $index + 1])" wire:model="fields.{{ $index }}.label" id="campo-pergunta-{{ $index }}" name="fields.{{ $index }}.label" />
                                    </div>
                                </div>
                                <div class="grid gap-3 sm:grid-cols-2">
                                    <x-select :label="__('Tipo de resposta')" wire:model.live="fields.{{ $index }}.type" id="campo-tipo-{{ $index }}" name="fields.{{ $index }}.type" :options="\App\Enums\TriageFieldType::options()" />
                                    @if ($field['type'] === \App\Enums\TriageFieldType::Choice->value)
                                        <x-input :label="__('Opções')" wire:model="fields.{{ $index }}.options_text" id="campo-opcoes-{{ $index }}" name="fields.{{ $index }}.options_text" :hint="__('Separe por vírgula. Ex.: Casa, Apartamento')" />
                                    @endif
                                </div>
                                @if ($field['type'] === \App\Enums\TriageFieldType::Cpf->value)
                                    <p class="flex gap-1.5 text-xs text-muted"><x-icon name="shield-check" class="size-4 shrink-0" /> {{ __('O documento (:document) é conferido e aparece escondido na ficha. O assistente avisa o cliente que o dado é só para analisar o pedido.', ['document' => \App\Support\IdDocument::label()]) }}</p>
                                @elseif ($field['type'] === \App\Enums\TriageFieldType::Photo->value)
                                    <p class="flex gap-1.5 text-xs text-muted"><x-icon name="camera" class="size-4 shrink-0" /> {{ __('O assistente pede a foto e guarda para você ver na conversa.') }}</p>
                                @endif
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <x-switch :label="__('Obrigatória')" wire:model="fields.{{ $index }}.required" id="campo-obrigatoria-{{ $index }}" />
                                    <div class="flex gap-1">
                                        @if ($index > 0)
                                            <x-button variant="ghost" size="sm" wire:click="moveFieldUp({{ $index }})" icon="arrow-left" class="[&_svg]:rotate-90" aria-label="{{ __('Subir a pergunta :number', ['number' => $index + 1]) }}">{{ __('Subir') }}</x-button>
                                        @endif
                                        <x-button variant="ghost" size="sm" wire:click="removeField({{ $index }})" icon="trash" aria-label="{{ __('Tirar a pergunta :number', ['number' => $index + 1]) }}">{{ __('Tirar') }}</x-button>
                                    </div>
                                </div>
                            </x-card>
                        </li>
                    @endforeach
                </ol>

                @if (count($fields) < \App\Support\Triage\TriageFields::MAX_FIELDS)
                    <x-button variant="dashed" icon="plus" wire:click="addField" block class="mt-3">{{ __('Adicionar pergunta') }}</x-button>
                @endif
            </section>

            {{-- Critérios --}}
            <section aria-labelledby="criterios">
                <h2 id="criterios" class="text-lg font-bold text-ink">{{ __('Quando você atende') }}</h2>
                <p class="mt-1 text-sm text-muted">{{ __('O assistente usa isso só para organizar a ficha. Quem decide é sempre você.') }}</p>
                <x-card class="mt-3 space-y-4">
                    <x-textarea :label="__('Eu atendo quando...')" wire:model="acceptWhen" rows="2" :hint="__('Ex.: Saiu da empresa há menos de 2 anos.')" />
                    <x-textarea :label="__('Eu não atendo quando...')" wire:model="rejectWhen" rows="2" :hint="__('Ex.: Mora fora da minha região.')" />
                </x-card>
            </section>

            <x-card>
                <x-switch :label="__('Ficha ligada')" :description="__('Desligada, o assistente não faz estas perguntas.')" wire:model="active" />
            </x-card>

            <div class="flex flex-col gap-3">
                <x-button type="submit" size="lg" icon="check" block wire:loading.attr="disabled" wire:target="save">
                    <span wire:loading.remove wire:target="save">{{ __('Salvar ficha') }}</span>
                    <span wire:loading wire:target="save">{{ __('Salvando...') }}</span>
                </x-button>
                @if ($scriptId)
                    <x-button variant="ghost" icon="trash" block x-on:click="$dispatch('open-modal', 'apagar-ficha')">{{ __('Apagar ficha') }}</x-button>
                @else
                    <x-button variant="ghost" icon="arrow-left" block wire:click="backToStart">{{ __('Voltar e começar de outro jeito') }}</x-button>
                @endif
            </div>
        </form>

        @if ($scriptId)
            <x-modal
                name="apagar-ficha"
                :title="__('Apagar esta ficha?')"
                :description="__('O assistente para de fazer estas perguntas. As fichas que já foram preenchidas nas conversas continuam lá.')"
                :confirm-label="__('Sim, apagar')"
                confirm-action="delete"
                variant="danger"
                icon="trash"
            />
        @endif
    @endif
</div>
