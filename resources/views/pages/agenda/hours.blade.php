<?php

use App\Support\Demo\AppointmentRepository;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Horários de trabalho: em quais dias e de que horas a que horas o prestador atende.
 * Usados nos horários livres da agenda e pelo assistente, que só marca clientes dentro deles.
 */
new #[Title('Seus horários de trabalho')] class extends Component
{
    /**
     * Dia da semana (1 = segunda ... 7 = domingo) => trabalha, início e fim.
     *
     * @var array<int, array{works: bool, start: string, end: string}>
     */
    public array $days = [];

    public ?string $notice = null;

    public function mount(AppointmentRepository $appointments): void
    {
        foreach ($appointments->workingHours() as $day => $hours) {
            $this->days[$day] = [
                'works' => $hours !== null,
                'start' => $hours['start'] ?? '08:00',
                'end' => $hours['end'] ?? '18:00',
            ];
        }
    }

    public function save(AppointmentRepository $appointments): void
    {
        $this->resetErrorBag();
        $hours = [];

        foreach (array_keys(AppointmentRepository::WEEKDAYS) as $day) {
            $entry = $this->days[$day] ?? ['works' => false, 'start' => '08:00', 'end' => '18:00'];

            if (! $entry['works']) {
                $hours[$day] = null;

                continue;
            }

            if (! array_key_exists($entry['start'], self::times()) || ! array_key_exists($entry['end'], self::times()) || $entry['start'] >= $entry['end']) {
                $this->addError("days.{$day}.end", __('O fim precisa ser depois do início.'));

                continue;
            }

            $hours[$day] = ['start' => $entry['start'], 'end' => $entry['end']];
        }

        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }

        $appointments->saveWorkingHours($hours);
        $this->notice = __('Horários guardados. O assistente só marca clientes dentro deles.');
    }

    /**
     * Copia o horário de segunda-feira para os outros dias úteis (terça a sexta).
     */
    public function copyMondayToWeekdays(): void
    {
        foreach ([2, 3, 4, 5] as $day) {
            $this->days[$day] = $this->days[1];
        }
    }

    /**
     * Horários oferecidos (de 30 em 30 minutos, das 05:00 às 23:30).
     *
     * @return array<string, string>
     */
    public static function times(): array
    {
        $times = [];

        for ($minutes = 5 * 60; $minutes <= 23 * 60 + 30; $minutes += 30) {
            $time = sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
            $times[$time] = $time;
        }

        return $times;
    }
};
?>

<div class="mx-auto max-w-2xl">
    <x-page-header :title="__('Seus horários de trabalho')" :subtitle="__('O assistente só marca clientes nesses horários')" :back="route('agenda.index')" />

    @if ($notice)
        <p class="mb-4 flex items-start gap-2 rounded-control bg-success-soft px-3 py-2 text-sm text-success" role="status" data-horarios-salvos>
            <x-icon name="check-circle" class="mt-0.5 size-4 shrink-0" />
            {{ $notice }}
        </p>
    @endif

    <form wire:submit="save" class="space-y-4">
        <x-card :padding="false" class="divide-y divide-line">
            @foreach (\App\Support\Demo\AppointmentRepository::WEEKDAYS as $day => $dayName)
                <div wire:key="dia-{{ $day }}" class="space-y-3 p-4" data-dia="{{ $day }}">
                    <x-switch :label="\Illuminate\Support\Str::ucfirst(\Illuminate\Support\Carbon::create(2024, 1, $day)->locale(app()->getLocale())->dayName)" :description="$days[$day]['works'] ? __('Trabalho neste dia') : __('Folga')" wire:model.live="days.{{ $day }}.works" />

                    @if ($days[$day]['works'])
                        <div class="grid grid-cols-2 gap-3">
                            <x-select :label="__('Começo às')" :options="$this->times()" wire:model="days.{{ $day }}.start" :id="'inicio-'.$day" />
                            <x-select :label="__('Término às')" :options="$this->times()" wire:model="days.{{ $day }}.end" :id="'fim-'.$day" :error="$errors->first('days.'.$day.'.end')" />
                        </div>
                        @if ($day === 1)
                            <button type="button" wire:click="copyMondayToWeekdays" class="text-sm font-semibold text-brand underline-offset-2 hover:underline" data-copiar-segunda>
                                {{ __('Usar este horário de terça a sexta') }}
                            </button>
                        @endif
                    @endif
                </div>
            @endforeach
        </x-card>

        <p class="flex items-start gap-2 text-sm text-muted">
            <x-icon name="info" class="mt-0.5 size-4 shrink-0" />
            {{ __('Você continua podendo marcar fora desses horários pela agenda. Eles valem para as sugestões de horário livre e para o assistente.') }}
        </p>

        <x-button type="submit" size="lg" block icon="check" wire:loading.attr="disabled" wire:target="save">{{ __('Guardar horários') }}</x-button>
    </form>
</div>
