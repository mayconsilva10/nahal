<?php

use App\Support\Demo\AppointmentRepository;
use App\Support\Demo\ServiceOrderRepository;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Agenda (§7.6, mockup tela 8): compromissos do dia com navegação entre dias, visão da semana,
 * aviso de horários em conflito, serviços aprovados que ainda não têm data e o que o assistente marcou,
 * remarcou ou desmarcou pelo WhatsApp (até o prestador conferir).
 *
 * Endereço: ?dia=AAAA-MM-DD (padrão: hoje) e ?visao=semana. Simulação: ?simular=vazio (agenda sem compromissos).
 */
new #[Title('Agenda')] class extends Component
{
    #[Url(as: 'dia', except: '')]
    public string $day = '';

    #[Url(as: 'visao', except: 'dia')]
    public string $view = 'dia';

    public bool $simulateEmpty = false;

    public ?string $notice = null;

    public function mount(): void
    {
        $this->simulateEmpty = request()->query('simular') === 'vazio';
        $this->notice = session('appointment_notice');

        if (! in_array($this->view, ['dia', 'semana'], true)) {
            $this->view = 'dia';
        }

        $this->day = $this->normalizeDay($this->day);
    }

    public function setView(string $view): void
    {
        $this->view = $view === 'semana' ? 'semana' : 'dia';
        unset($this->conflictingIds);
    }

    /**
     * Avança (1) ou volta (-1) um dia, ou uma semana na visão da semana.
     */
    public function move(int $direction): void
    {
        $days = ($direction < 0 ? -1 : 1) * ($this->view === 'semana' ? 7 : 1);

        $this->goTo($this->selectedDay->addDays($days)->toDateString());
    }

    public function goTo(string $date): void
    {
        $this->day = $this->normalizeDay($date);
        $this->notice = null;
        unset($this->selectedDay, $this->appointments, $this->week, $this->conflictingIds);
    }

    public function goToToday(): void
    {
        $this->goTo(\App\Support\Localization::now()->toDateString());
    }

    /**
     * Abre um dia da semana na visão do dia.
     */
    public function openDay(string $date): void
    {
        $this->goTo($date);
        $this->view = 'dia';
    }

    /**
     * O prestador viu tudo o que o assistente fez na agenda e concorda.
     */
    public function confirmAssistantChanges(AppointmentRepository $appointments): void
    {
        foreach ($this->assistantChanges as $appointment) {
            $appointments->confirmAssistantAction($appointment['id']);
        }

        unset($this->assistantChanges, $this->appointments, $this->week);
        $this->notice = __('Pronto, tudo conferido.');
    }

    /**
     * Compromissos que o assistente marcou, remarcou ou desmarcou e o prestador ainda não conferiu.
     *
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function assistantChanges(): Collection
    {
        return $this->simulateEmpty ? collect() : app(AppointmentRepository::class)->awaitingReview();
    }

    #[Computed]
    public function selectedDay(): CarbonImmutable
    {
        return $this->day === '' ? CarbonImmutable::today(\App\Support\Localization::organizationTimezone()) : CarbonImmutable::parse($this->day, \App\Support\Localization::organizationTimezone())->startOfDay();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function appointments(): Collection
    {
        return $this->simulateEmpty ? collect() : app(AppointmentRepository::class)->forDay($this->selectedDay);
    }

    /**
     * @return Collection<string, array{day: CarbonInterface, appointments: Collection<int, array<string, mixed>>}>
     */
    #[Computed]
    public function week(): Collection
    {
        $week = app(AppointmentRepository::class)->forWeek($this->selectedDay);

        return $this->simulateEmpty
            ? $week->map(fn (array $entry): array => [...$entry, 'appointments' => collect()])
            : $week;
    }

    /**
     * @return list<int>
     */
    #[Computed]
    public function conflictingIds(): array
    {
        if ($this->simulateEmpty) {
            return [];
        }

        $repository = app(AppointmentRepository::class);

        return $this->view === 'semana'
            ? $this->week->flatMap(fn (array $entry): array => $repository->conflictingIdsOn($entry['day']))->values()->all()
            : $repository->conflictingIdsOn($this->selectedDay);
    }

    /**
     * Ordens de serviço aprovadas que esperam uma data.
     *
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function ordersWithoutDate(): Collection
    {
        return $this->simulateEmpty ? collect() : app(ServiceOrderRepository::class)->withoutDate();
    }

    /**
     * Título do dia: "Hoje, 13 de dezembro", "Amanhã, 14 de dezembro" ou "Terça-feira, 15 de dezembro".
     */
    public function dayTitle(CarbonInterface $date): string
    {
        $prefix = match (true) {
            $date->isToday() => __('Hoje'),
            $date->isTomorrow() => __('Amanhã'),
            $date->isYesterday() => __('Ontem'),
            default => ucfirst(\App\Support\Formatter::weekday($date)),
        };

        $longDate = $date->isSameYear(\App\Support\Localization::now())
            ? \App\Support\Formatter::longDate($date)
            : __(':date de :year', ['date' => \App\Support\Formatter::longDate($date), 'year' => $date->year]);

        return $prefix.', '.$longDate;
    }

    /**
     * Título da semana: "7 a 13 de dezembro" (ou "28 de dezembro a 3 de janeiro").
     */
    public function weekTitle(): string
    {
        $first = $this->week->first()['day'];
        $last = $this->week->last()['day'];

        return __(':start a :end', ['start' => $first->isSameMonth($last) ? $first->day : \App\Support\Formatter::longDate($first), 'end' => \App\Support\Formatter::longDate($last)]);
    }

    /**
     * Cor da faixa lateral do compromisso conforme a situação.
     *
     * @param  array<string, mixed>  $appointment
     */
    public function statusBar(array $appointment): string
    {
        return match ($appointment['status']) {
            'Confirmado' => 'bg-success',
            'Agendado' => 'bg-info',
            'Cancelado' => 'bg-danger/50',
            default => 'bg-muted/40',
        };
    }

    private function normalizeDay(string $value): string
    {
        if ($value === '' || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return '';
        }

        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);
        } catch (\Throwable) {
            return '';
        }

        if ($date === null || $date->format('Y-m-d') !== $value) {
            return '';
        }

        return $date->isToday() ? '' : $value;
    }
};
?>

@php
    $selectedDay = $this->selectedDay;
    $conflicts = $this->conflictingIds;
    $newUrl = route('agenda.create', $selectedDay->isToday() || $selectedDay->isPast() ? [] : ['dia' => $selectedDay->toDateString()]);
@endphp

<div>
    <x-page-header :title="__('Agenda')" :subtitle="$view === 'semana' ? __('Semana de :week', ['week' => $this->weekTitle()]) : $this->dayTitle($selectedDay)">
        <x-slot:actions>
            <x-button variant="secondary" :href="route('agenda.hours')" icon="clock" data-horarios-trabalho>{{ __('Seus horários') }}</x-button>
            <span class="hidden lg:inline-flex"><x-button :href="$newUrl" icon="plus">{{ __('Novo compromisso') }}</x-button></span>
        </x-slot:actions>
    </x-page-header>

    @if ($notice)
        <p class="mb-4 flex items-start gap-2 rounded-control bg-success-soft px-3 py-2 text-sm text-success" role="status">
            <x-icon name="check-circle" class="mt-0.5 size-4 shrink-0" />
            {{ $notice }}
        </p>
    @endif

    @if ($this->assistantChanges->isNotEmpty())
        @php($changes = $this->assistantChanges)
        <x-card class="mb-4 border border-info/30" data-mudancas-ia>
            <div class="flex items-start gap-3">
                <span class="grid size-10 shrink-0 place-items-center rounded-full bg-info-soft text-info"><x-icon name="sparkles" class="size-5" /></span>
                <div class="min-w-0 flex-1">
                    <h2 class="font-semibold text-ink">{{ __('O assistente mexeu na sua agenda') }}</h2>
                    <p class="text-sm text-muted">{{ trans_choice('Ele combinou com o cliente pelo WhatsApp. Toque para conferir ou desfazer.|Ele combinou com os clientes pelo WhatsApp. Toque para conferir ou desfazer.', $changes->count()) }}</p>
                    <ul class="mt-2 divide-y divide-line">
                        @foreach ($changes as $change)
                            <li wire:key="mudanca-ia-{{ $change['id'] }}">
                                <a href="{{ route('agenda.show', $change['id']) }}" class="flex items-center gap-2 py-2 text-sm hover:underline" data-mudanca-ia="{{ $change['id'] }}">
                                    <span class="min-w-0 flex-1">
                                        <span class="block font-semibold text-ink">{{ $change['client_name'] }}</span>
                                        <span class="block text-muted">{{ \App\Support\Agenda\AppointmentBooker::describeAction($change) }}</span>
                                    </span>
                                    <x-icon name="chevron-right" class="size-4 shrink-0 text-muted" />
                                </a>
                            </li>
                        @endforeach
                    </ul>
                    <x-button size="sm" variant="secondary" icon="check" class="mt-2" wire:click="confirmAssistantChanges" wire:loading.attr="disabled" data-conferir-tudo-ia>{{ __('Está tudo certo') }}</x-button>
                </div>
            </div>
        </x-card>
    @endif

    {{-- Navegação entre dias/semanas --}}
    <div class="mb-4 flex flex-wrap items-center gap-2">
        <x-card :padding="false" class="flex w-full min-w-0 items-center gap-1 p-1 lg:w-auto lg:flex-1">
            <button type="button" wire:click="move(-1)" class="grid size-11 shrink-0 place-items-center rounded-full text-brand hover:bg-brand-soft" aria-label="{{ $view === 'semana' ? __('Semana anterior') : __('Dia anterior') }}">
                <x-icon name="chevron-left" />
            </button>
            <p class="min-w-0 flex-1 truncate text-center font-semibold text-ink" aria-live="polite" data-periodo>
                {{ $view === 'semana' ? $this->weekTitle() : $this->dayTitle($selectedDay) }}
            </p>
            <button type="button" wire:click="move(1)" class="grid size-11 shrink-0 place-items-center rounded-full text-brand hover:bg-brand-soft" aria-label="{{ $view === 'semana' ? __('Próxima semana') : __('Próximo dia') }}">
                <x-icon name="chevron-right" />
            </button>
        </x-card>

        <div class="flex w-full items-center justify-end gap-2 lg:w-auto">
            @unless ($view === 'dia' ? $selectedDay->isToday() : $selectedDay->isSameWeek(\App\Support\Localization::now()) && $selectedDay->startOfWeek(\Carbon\CarbonInterface::MONDAY)->isSameDay(\App\Support\Localization::now()->startOfWeek(\Carbon\CarbonInterface::MONDAY)))
                <x-button variant="secondary" wire:click="goToToday" data-ir-hoje>{{ __('Hoje') }}</x-button>
            @endunless
            <x-tabs :label="__('Forma de ver a agenda')">
                <x-tabs.item wire:click="setView('dia')" :active="$view === 'dia'">{{ __('Dia') }}</x-tabs.item>
                <x-tabs.item wire:click="setView('semana')" :active="$view === 'semana'">{{ __('Semana') }}</x-tabs.item>
            </x-tabs>
        </div>
    </div>

    <div wire:loading.class="opacity-60" wire:target="move, goTo, goToToday, openDay, setView">
        @if ($view === 'dia')
            {{-- Faixa com os dias da semana --}}
            <nav aria-label="{{ __('Dias da semana') }}" class="mb-4 grid grid-cols-7 gap-1">
                @foreach ($this->week as $date => $entry)
                    @php($isSelected = $entry['day']->isSameDay($selectedDay))
                    @php($count = $entry['appointments']->where('status', '!=', 'Cancelado')->count())
                    <button
                        type="button"
                        wire:click="goTo('{{ $date }}')"
                        wire:key="faixa-{{ $date }}"
                        @class([
                            'flex min-h-14 flex-col items-center justify-center rounded-control text-sm transition-colors',
                            'bg-brand text-white shadow-card' => $isSelected,
                            'bg-surface text-ink hover:bg-brand-soft' => ! $isSelected,
                        ])
                        @if ($isSelected) aria-current="date" @endif
                        aria-label="{{ $this->dayTitle($entry['day']) }}, {{ $count ? trans_choice(':count compromisso|:count compromissos', $count) : __('livre') }}"
                    >
                        <span @class(['text-xs', 'text-white/80' => $isSelected, 'text-muted' => ! $isSelected])>{{ mb_substr(\App\Support\Formatter::weekday($entry['day']), 0, 3) }}</span>
                        <span class="font-bold">{{ $entry['day']->day }}</span>
                        <span @class(['mt-0.5 size-1.5 rounded-full', 'bg-transparent' => $count === 0, 'bg-white' => $count > 0 && $isSelected, 'bg-info' => $count > 0 && ! $isSelected, 'ring-1 ring-current' => $entry['day']->isToday() && $count === 0]) aria-hidden="true"></span>
                    </button>
                @endforeach
            </nav>

            <div class="grid grid-cols-1 gap-4 lg:grid-cols-[minmax(0,1fr)_20rem] lg:items-start lg:gap-6">
                <section aria-label="{{ __('Compromissos do dia') }}" class="min-w-0 space-y-3">
                    @if (count($conflicts) > 0)
                        <p class="flex items-start gap-2 rounded-control bg-warning-soft px-3 py-2 text-sm text-warning-strong" role="note" data-aviso-conflito>
                            <x-icon name="alert" class="mt-0.5 size-4 shrink-0" />
                            {{ __('Há compromissos no mesmo horário neste dia. Confira os marcados e remarque um deles, se precisar.') }}
                        </p>
                    @endif

                    @if ($this->appointments->isEmpty())
                        <x-card>
                            <x-empty-state icon="calendar" :title="$selectedDay->isToday() ? __('Nenhum compromisso hoje') : __('Nenhum compromisso neste dia')" :description="$selectedDay->isPast() && ! $selectedDay->isToday() ? __('Este dia já passou e ficou livre.') : __('Dia livre. Marque um atendimento quando o cliente combinar.')">
                                @unless ($selectedDay->isPast() && ! $selectedDay->isToday())
                                    <x-button :href="$newUrl" icon="plus">{{ __('Agendar serviço') }}</x-button>
                                @endunless
                            </x-empty-state>
                        </x-card>
                    @else
                        <x-card :padding="false">
                            <ul class="divide-y divide-line">
                                @foreach ($this->appointments as $appointment)
                                    @php($isCancelled = $appointment['status'] === 'Cancelado')
                                    <li wire:key="compromisso-{{ $appointment['id'] }}">
                                        <a href="{{ route('agenda.show', $appointment['id']) }}" class="flex gap-3 p-4 hover:bg-background" data-compromisso="{{ $appointment['id'] }}">
                                            <span class="w-14 shrink-0">
                                                <span @class(['block font-bold', 'text-muted line-through' => $isCancelled, 'text-ink' => ! $isCancelled])>{{ \App\Support\Formatter::time($appointment['starts_at']) }}</span>
                                                <span class="block text-xs text-muted">{{ __('até :time', ['time' => \App\Support\Formatter::time(\App\Support\Demo\AppointmentRepository::endsAt($appointment))]) }}</span>
                                            </span>
                                            <span @class(['w-1 shrink-0 self-stretch rounded-full', $this->statusBar($appointment)]) aria-hidden="true"></span>
                                            <span class="min-w-0 flex-1">
                                                <span @class(['block font-semibold', 'text-muted' => $isCancelled, 'text-ink' => ! $isCancelled])>{{ $appointment['service'] }}</span>
                                                <span class="block truncate text-sm text-muted">{{ $appointment['client_name'] }}</span>
                                                <span class="flex items-center gap-1 truncate text-sm text-muted"><x-icon name="map-pin" class="size-4 shrink-0" /> <span class="truncate">{{ $appointment['address'] ?: __('Endereço a combinar') }}</span></span>
                                                <span class="mt-1.5 flex flex-wrap gap-1.5">
                                                    <x-badge>{{ __($appointment['status']) }}</x-badge>
                                                    @if (! empty($appointment['booked_by_assistant']))
                                                        <x-badge tone="info" icon="sparkles" data-marcado-ia>{{ __('Pelo assistente') }}</x-badge>
                                                    @endif
                                                    @if (in_array($appointment['id'], $conflicts, true))
                                                        <x-badge tone="warning" icon="alert" data-conflito>{{ __('Horário em conflito') }}</x-badge>
                                                    @endif
                                                </span>
                                            </span>
                                            <x-icon name="chevron-right" class="size-5 shrink-0 self-center text-muted" />
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        </x-card>
                    @endif

                    @if ($this->appointments->isNotEmpty() && ! ($selectedDay->isPast() && ! $selectedDay->isToday()))
                        <x-button variant="dashed" block :href="$newUrl" icon="plus">{{ __('Agendar novo serviço') }}</x-button>
                    @endif
                </section>

                @include('partials.agenda-without-date', ['orders' => $this->ordersWithoutDate])
            </div>
        @else
            {{-- Visão da semana --}}
            <section aria-label="{{ __('Compromissos da semana') }}" class="space-y-4">
                @if (count($conflicts) > 0)
                    <p class="flex items-start gap-2 rounded-control bg-warning-soft px-3 py-2 text-sm text-warning-strong" role="note" data-aviso-conflito>
                        <x-icon name="alert" class="mt-0.5 size-4 shrink-0" />
                        {{ __('Há compromissos no mesmo horário nesta semana. Confira os marcados.') }}
                    </p>
                @endif

                <div class="grid gap-3 lg:grid-cols-7 lg:gap-2">
                    @foreach ($this->week as $date => $entry)
                        <div wire:key="semana-{{ $date }}" @class(['min-w-0 rounded-card border bg-surface p-3 shadow-card lg:min-h-64 lg:p-2', 'border-brand' => $entry['day']->isToday(), 'border-transparent' => ! $entry['day']->isToday()]) data-dia-semana="{{ $date }}">
                            <button type="button" wire:click="openDay('{{ $date }}')" class="mb-2 flex w-full items-baseline gap-2 rounded-control text-left hover:underline lg:flex-col lg:gap-0" aria-label="{{ __('Ver :day', ['day' => $this->dayTitle($entry['day'])]) }}">
                                <span class="text-sm font-semibold text-muted">{{ mb_substr(\App\Support\Formatter::weekday($entry['day']), 0, 3) }}</span>
                                <span @class(['text-lg font-bold', 'text-brand' => $entry['day']->isToday(), 'text-ink' => ! $entry['day']->isToday()])>{{ $entry['day']->format('d/m') }}</span>
                                @if ($entry['day']->isToday())
                                    <span class="text-xs font-semibold text-brand">{{ __('Hoje') }}</span>
                                @endif
                            </button>

                            @forelse ($entry['appointments'] as $appointment)
                                @php($isCancelled = $appointment['status'] === 'Cancelado')
                                <a href="{{ route('agenda.show', $appointment['id']) }}" wire:key="semana-compromisso-{{ $appointment['id'] }}" @class([
                                    'mb-1.5 flex gap-2 rounded-control bg-background p-2 text-sm hover:bg-brand-soft',
                                    'ring-1 ring-warning' => in_array($appointment['id'], $conflicts, true),
                                ]) data-compromisso="{{ $appointment['id'] }}">
                                    <span @class(['w-1 shrink-0 rounded-full', $this->statusBar($appointment)]) aria-hidden="true"></span>
                                    <span class="min-w-0 flex-1">
                                        <span @class(['block text-xs font-bold', 'text-muted line-through' => $isCancelled, 'text-ink' => ! $isCancelled])>{{ \App\Support\Formatter::time($appointment['starts_at']) }}</span>
                                        <span @class(['block font-semibold leading-snug break-words lg:line-clamp-3 lg:text-xs', 'text-muted' => $isCancelled, 'text-ink' => ! $isCancelled])>{{ $appointment['service'] }}</span>
                                        <span class="block truncate text-xs text-muted">{{ $appointment['client_name'] }}{{ $isCancelled ? ' · '.__('Cancelado') : '' }}</span>
                                        @if (! empty($appointment['booked_by_assistant']))
                                            <span class="flex items-center gap-1 text-xs text-info" data-marcado-ia><x-icon name="sparkles" class="size-3" /> {{ __('Assistente') }}</span>
                                        @endif
                                    </span>
                                </a>
                            @empty
                                <p class="text-sm text-muted">{{ __('Livre') }}</p>
                            @endforelse
                        </div>
                    @endforeach
                </div>

                <div class="lg:max-w-md">
                    @include('partials.agenda-without-date', ['orders' => $this->ordersWithoutDate])
                </div>
            </section>
        @endif
    </div>
</div>
