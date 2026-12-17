<?php

namespace App\Support\Demo;

use App\Support\Localization;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Compromissos fictícios da agenda (§7.6).
 *
 * Registro: id, client_id, client_name, service, address, starts_at, duration_minutes, status, notes,
 * service_order_id (ordem de serviço ligada, quando houver), conversation_id e os campos do assistente
 * (booked_by_assistant, assistant_action, assistant_evidence, assistant_previous_starts_at, assistant_previous_status,
 * assistant_acted_at, assistant_reviewed_at), preenchidos quando o assistente marca, remarca ou desmarca pelo WhatsApp.
 * Situações: "Agendado", "Confirmado", "Concluído", "Cancelado".
 *
 * Também guarda os dias e horários de trabalho do prestador (WORKING_HOURS_KEY), usados nos horários livres.
 */
class AppointmentRepository extends DemoRepository
{
    public const STATUSES = ['Agendado', 'Confirmado', 'Concluído', 'Cancelado'];

    /**
     * Durações oferecidas no agendamento (minutos => rótulo).
     */
    public const DURATIONS = [
        30 => '30 minutos',
        60 => '1 hora',
        90 => '1 hora e 30 minutos',
        120 => '2 horas',
        180 => '3 horas',
        240 => '4 horas',
        480 => 'O dia todo',
    ];

    /**
     * Dias da semana (ISO: 1 = segunda ... 7 = domingo) => nome mostrado nos horários de trabalho.
     */
    public const WEEKDAYS = [
        1 => 'Segunda-feira',
        2 => 'Terça-feira',
        3 => 'Quarta-feira',
        4 => 'Quinta-feira',
        5 => 'Sexta-feira',
        6 => 'Sábado',
        7 => 'Domingo',
    ];

    /**
     * Horário de trabalho até o prestador ajustar: segunda a sexta das 8h às 18h, sábado até o meio-dia.
     *
     * @var array<int, array{start: string, end: string}|null>
     */
    public const DEFAULT_WORKING_HOURS = [
        1 => ['start' => '08:00', 'end' => '18:00'],
        2 => ['start' => '08:00', 'end' => '18:00'],
        3 => ['start' => '08:00', 'end' => '18:00'],
        4 => ['start' => '08:00', 'end' => '18:00'],
        5 => ['start' => '08:00', 'end' => '18:00'],
        6 => ['start' => '08:00', 'end' => '12:00'],
        7 => null,
    ];

    /**
     * Ações do assistente nos compromissos.
     */
    public const ASSISTANT_BOOKED = 'booked';

    public const ASSISTANT_RESCHEDULED = 'rescheduled';

    public const ASSISTANT_CANCELLED = 'cancelled';

    public const ASSISTANT_UNDONE = 'undone';

    private const WORKING_HOURS_KEY = 'working_hours';

    /**
     * Duração de cada serviço do catálogo, em minutos.
     */
    private const SERVICE_DURATIONS = [
        '30 minutos' => 30,
        '1 hora' => 60,
        '1 hora e 30 minutos' => 90,
        '2 horas' => 120,
        '3 horas' => 180,
        '4 horas' => 240,
        'Meio dia' => 240,
        '1 dia' => 480,
    ];

    protected function collection(): string
    {
        return 'appointments';
    }

    /**
     * Converte a duração do catálogo ("1 hora e 30 minutos") em minutos. Sem duração = 1 hora.
     */
    public static function minutesFromServiceDuration(?string $duration): int
    {
        return self::SERVICE_DURATIONS[$duration] ?? 60;
    }

    /**
     * Rótulo da duração ("1 hora e 30 minutos").
     */
    public static function durationLabel(int $minutes): string
    {
        if (isset(self::DURATIONS[$minutes])) {
            return __(self::DURATIONS[$minutes]);
        }

        $hours = intdiv($minutes, 60);
        $rest = $minutes % 60;
        $hoursLabel = trans_choice(':count hora|:count horas', $hours);
        $minutesLabel = __(':count minutos', ['count' => $rest]);

        return match (true) {
            $hours > 0 && $rest > 0 => __(':hours e :minutes', ['hours' => $hoursLabel, 'minutes' => $minutesLabel]),
            $hours > 0 => $hoursLabel,
            default => $minutesLabel,
        };
    }

    /**
     * Horário de término do compromisso.
     *
     * @param  array<string, mixed>  $appointment
     */
    public static function endsAt(array $appointment): CarbonInterface
    {
        return $appointment['starts_at']->copy()->addMinutes((int) $appointment['duration_minutes']);
    }

    /**
     * Ações possíveis para a situação atual: confirmar, concluir (só de hoje para trás), cancelar e remarcar.
     *
     * @param  array<string, mixed>  $appointment
     * @return list<string>
     */
    public static function availableActions(array $appointment): array
    {
        $hasStarted = $appointment['starts_at']->lessThanOrEqualTo(Localization::now()->endOfDay());

        return match ($appointment['status']) {
            'Agendado' => array_values(array_filter(['confirm', $hasStarted ? 'complete' : null, 'reschedule', 'cancel'])),
            'Confirmado' => array_values(array_filter([$hasStarted ? 'complete' : null, 'reschedule', 'cancel'])),
            'Cancelado' => ['reschedule'],
            default => [],
        };
    }

    /**
     * Compromisso que ainda pode ser alterado (concluídos ficam só no histórico).
     *
     * @param  array<string, mixed>  $appointment
     */
    public static function isEditable(array $appointment): bool
    {
        return $appointment['status'] !== 'Concluído';
    }

    /**
     * Compromissos de hoje (exceto cancelados), em ordem de horário.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function today(): Collection
    {
        return $this->active()
            ->filter(fn (array $appointment): bool => $appointment['starts_at']->isToday())
            ->values();
    }

    /**
     * Próximos compromissos a partir do início de hoje (exceto cancelados e concluídos).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function upcoming(int $limit = 4): Collection
    {
        return $this->active()
            ->filter(fn (array $appointment): bool => $appointment['status'] !== 'Concluído'
                && $appointment['starts_at']->greaterThanOrEqualTo(Localization::now()->startOfDay()))
            ->take($limit)
            ->values();
    }

    /**
     * Todos os compromissos do dia (inclusive cancelados), em ordem de horário.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function forDay(CarbonInterface $day): Collection
    {
        return $this->sorted()
            ->filter(fn (array $appointment): bool => $appointment['starts_at']->isSameDay($day))
            ->values();
    }

    /**
     * Compromissos de cada dia da semana (segunda a domingo) que contém a data.
     *
     * @return Collection<string, array{day: CarbonInterface, appointments: Collection<int, array<string, mixed>>}>
     */
    public function forWeek(CarbonInterface $day): Collection
    {
        $monday = $day->copy()->startOfWeek(CarbonInterface::MONDAY)->startOfDay();

        return collect(range(0, 6))->mapWithKeys(function (int $offset) use ($monday): array {
            $date = $monday->copy()->addDays($offset);

            return [$date->toDateString() => ['day' => $date, 'appointments' => $this->forDay($date)]];
        });
    }

    /**
     * Compromissos (não cancelados) que ocupam parte do horário informado.
     * Dois horários se chocam quando um começa antes do outro terminar.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function conflictsFor(CarbonInterface $startsAt, int $durationMinutes, ?int $ignoreId = null): Collection
    {
        $endsAt = $startsAt->copy()->addMinutes($durationMinutes);

        return $this->active()
            ->filter(fn (array $appointment): bool => $appointment['id'] !== $ignoreId
                && $appointment['starts_at']->lessThan($endsAt)
                && $startsAt->lessThan(self::endsAt($appointment)))
            ->values();
    }

    /**
     * Ids dos compromissos do dia que se chocam com outro compromisso.
     *
     * @return list<int>
     */
    public function conflictingIdsOn(CarbonInterface $day): array
    {
        return $this->forDay($day)
            ->reject(fn (array $appointment): bool => $appointment['status'] === 'Cancelado')
            ->filter(fn (array $appointment): bool => $this->conflictsFor($appointment['starts_at'], (int) $appointment['duration_minutes'], $appointment['id'])->isNotEmpty())
            ->pluck('id')
            ->values()
            ->all();
    }

    /**
     * Próximos horários livres do dia (de 30 em 30 minutos, dentro do horário de trabalho e nunca no passado).
     *
     * @return list<string> horários no formato "HH:MM"
     */
    public function freeSlots(CarbonInterface $day, int $durationMinutes, ?int $ignoreId = null, int $limit = 4): array
    {
        $hours = $this->hoursOn($day);

        if ($hours === null) {
            return [];
        }

        $slot = $hours['start'];
        $lastStart = $hours['end']->copy()->subMinutes($durationMinutes);
        $slots = [];

        while ($slot->lessThanOrEqualTo($lastStart) && count($slots) < $limit) {
            if ($slot->greaterThan(Localization::now()) && $this->conflictsFor($slot, $durationMinutes, $ignoreId)->isEmpty()) {
                $slots[] = $slot->format('H:i');
            }

            $slot = $slot->copy()->addMinutes(30);
        }

        return $slots;
    }

    /**
     * Trechos livres do dia dentro do horário de trabalho (a partir de agora), para o assistente oferecer ao cliente.
     *
     * @return list<array{start: CarbonInterface, end: CarbonInterface}>
     */
    public function freeWindows(CarbonInterface $day, int $minimumMinutes = 30): array
    {
        $hours = $this->hoursOn($day);

        if ($hours === null) {
            return [];
        }

        $cursor = $hours['start']->copy();

        if ($cursor->lessThan(Localization::now())) {
            // Começa no próximo horário redondo (de 30 em 30 minutos) a partir de agora.
            $cursor = Localization::now()->copy()->startOfMinute();
            $remainder = $cursor->minute % 30;

            if ($remainder > 0) {
                $cursor = $cursor->addMinutes(30 - $remainder);
            }
        }

        $windows = [];
        $busy = $this->active()
            ->filter(fn (array $appointment): bool => $appointment['starts_at']->isSameDay($day))
            ->map(fn (array $appointment): array => ['start' => $appointment['starts_at'], 'end' => self::endsAt($appointment)]);

        foreach ($busy as $period) {
            if ($period['start']->greaterThan($cursor)) {
                $windows[] = ['start' => $cursor->copy(), 'end' => $period['start']->min($hours['end'])->copy()];
            }

            $cursor = $cursor->max($period['end'])->copy();
        }

        $windows[] = ['start' => $cursor->copy(), 'end' => $hours['end']->copy()];

        return array_values(array_filter($windows, fn (array $window): bool => $window['start']->diffInMinutes($window['end'], false) >= $minimumMinutes));
    }

    /**
     * Dias e horários de trabalho (ISO: 1 = segunda ... 7 = domingo; null = folga).
     *
     * @return array<int, array{start: string, end: string}|null>
     */
    public function workingHours(): array
    {
        return self::resolveWorkingHours($this->storedWorkingHours());
    }

    /**
     * Completa os horários gravados com o padrão e descarta valores inválidos.
     *
     * @param  array<int|string, mixed>  $stored
     * @return array<int, array{start: string, end: string}|null>
     */
    public static function resolveWorkingHours(array $stored): array
    {
        $hours = [];

        foreach (self::DEFAULT_WORKING_HOURS as $day => $default) {
            if (! array_key_exists($day, $stored) && ! array_key_exists((string) $day, $stored)) {
                $hours[$day] = $default;

                continue;
            }

            $value = $stored[$day] ?? $stored[(string) $day] ?? null;
            $isValid = is_array($value)
                && preg_match('/^\d{2}:\d{2}$/', (string) ($value['start'] ?? ''))
                && preg_match('/^\d{2}:\d{2}$/', (string) ($value['end'] ?? ''))
                && $value['start'] < $value['end'];

            $hours[$day] = $isValid ? ['start' => $value['start'], 'end' => $value['end']] : null;
        }

        return $hours;
    }

    /**
     * @param  array<int, array{start: string, end: string}|null>  $hours
     */
    public function saveWorkingHours(array $hours): void
    {
        $this->storeWorkingHours(self::resolveWorkingHours($hours));
    }

    /**
     * Início e fim do expediente no dia (null = folga).
     *
     * @return array{start: CarbonInterface, end: CarbonInterface}|null
     */
    public function hoursOn(CarbonInterface $day): ?array
    {
        $hours = $this->workingHours()[$day->dayOfWeekIso] ?? null;

        if ($hours === null) {
            return null;
        }

        [$startHour, $startMinute] = array_map('intval', explode(':', $hours['start']));
        [$endHour, $endMinute] = array_map('intval', explode(':', $hours['end']));

        return [
            'start' => $day->copy()->setTime($startHour, $startMinute),
            'end' => $day->copy()->setTime($endHour, $endMinute),
        ];
    }

    /**
     * O atendimento começa e termina dentro do horário de trabalho do dia.
     */
    public function isWithinWorkingHours(CarbonInterface $startsAt, int $durationMinutes): bool
    {
        $hours = $this->hoursOn($startsAt);

        return $hours !== null
            && $startsAt->greaterThanOrEqualTo($hours['start'])
            && $startsAt->copy()->addMinutes($durationMinutes)->lessThanOrEqualTo($hours['end']);
    }

    /**
     * Resumo dos horários de trabalho: "Segunda-feira a sexta-feira: 08:00 às 18:00; Sábado: 08:00 às 12:00; Domingo: folga".
     */
    public function workingHoursSummary(): string
    {
        $groups = [];

        foreach ($this->workingHours() as $day => $hours) {
            $label = $hours === null ? 'folga' : $hours['start'].' às '.$hours['end'];
            $last = array_key_last($groups);

            if ($last !== null && $groups[$last]['label'] === $label) {
                $groups[$last]['to'] = $day;
            } else {
                $groups[] = ['from' => $day, 'to' => $day, 'label' => $label];
            }
        }

        return collect($groups)
            ->map(fn (array $group): string => self::WEEKDAYS[$group['from']]
                .($group['to'] !== $group['from'] ? ' a '.mb_strtolower(self::WEEKDAYS[$group['to']]) : '')
                .': '.$group['label'])
            ->implode('; ');
    }

    /**
     * O assistente marcou, remarcou ou desmarcou o compromisso e o prestador ainda não conferiu.
     *
     * @param  array<string, mixed>  $appointment
     */
    public static function awaitsReview(array $appointment): bool
    {
        return ! empty($appointment['booked_by_assistant'])
            && in_array($appointment['assistant_action'] ?? null, [self::ASSISTANT_BOOKED, self::ASSISTANT_RESCHEDULED, self::ASSISTANT_CANCELLED], true)
            && empty($appointment['assistant_reviewed_at']);
    }

    /**
     * Compromissos mexidos pelo assistente que o prestador ainda não conferiu, do mais recente para o mais antigo.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function awaitingReview(): Collection
    {
        return $this->all()
            ->filter(fn (array $appointment): bool => self::awaitsReview($appointment))
            ->sortByDesc(fn (array $appointment): int => ($appointment['assistant_acted_at'] ?? $appointment['starts_at'])->getTimestamp())
            ->values();
    }

    /**
     * O prestador conferiu o que o assistente fez.
     *
     * @return array<string, mixed>
     */
    public function confirmAssistantAction(int $id): array
    {
        $this->findOrFail($id);

        return $this->save(['id' => $id, 'assistant_reviewed_at' => Localization::now()]);
    }

    /**
     * Compromissos ligados a uma ordem de serviço (exceto cancelados).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function forServiceOrder(int $serviceOrderId): Collection
    {
        return $this->active()->where('service_order_id', $serviceOrderId)->values();
    }

    /**
     * Muda a situação seguindo as ações permitidas (confirmar, concluir, cancelar).
     *
     * @return array<string, mixed>
     */
    public function changeStatus(int $id, string $action): array
    {
        $appointment = $this->findOrFail($id);

        if (! in_array($action, self::availableActions($appointment), true) || $action === 'reschedule') {
            throw new InvalidArgumentException('Ação "'.$action.'" não permitida para compromisso '.$appointment['status'].'.');
        }

        return $this->save([
            'id' => $id,
            'status' => match ($action) {
                'confirm' => 'Confirmado',
                'complete' => 'Concluído',
                'cancel' => 'Cancelado',
            },
        ]);
    }

    /**
     * @return array<int|string, mixed>
     */
    protected function storedWorkingHours(): array
    {
        return $this->store->value(self::WORKING_HOURS_KEY);
    }

    /**
     * @param  array<int, array{start: string, end: string}|null>  $hours
     */
    protected function storeWorkingHours(array $hours): void
    {
        $this->store->putValue(self::WORKING_HOURS_KEY, $hours);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function active(): Collection
    {
        return $this->sorted()
            ->reject(fn (array $appointment): bool => $appointment['status'] === 'Cancelado')
            ->values();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function sorted(): Collection
    {
        return $this->all()
            ->sortBy(fn (array $appointment): int => $appointment['starts_at']->getTimestamp())
            ->values();
    }

    protected function seed(): array
    {
        $today = Localization::now()->startOfDay();

        return [
            [
                'id' => 1,
                'client_id' => 1,
                'client_name' => 'Carlos Souza',
                'service' => 'Instalação de ar-condicionado',
                'address' => 'Rua das Palmeiras, 120',
                'starts_at' => $today->copy()->setTime(8, 0),
                'duration_minutes' => 120,
                'status' => 'Confirmado',
                'notes' => 'Levar suporte metálico.',
                'service_order_id' => 1,
            ],
            [
                'id' => 2,
                'client_id' => 2,
                'client_name' => 'Fernanda Lima',
                'service' => 'Limpeza de ar-condicionado',
                'address' => 'Av. Brasil, 560',
                'starts_at' => $today->copy()->setTime(10, 30),
                'duration_minutes' => 90,
                'status' => 'Confirmado',
                'notes' => 'Dois aparelhos de 12.000 BTUs.',
                'service_order_id' => 2,
            ],
            [
                'id' => 3,
                'client_id' => 3,
                'client_name' => 'Roberto Alves',
                'service' => 'Manutenção preventiva',
                'address' => 'Rua São Pedro, 87',
                'starts_at' => $today->copy()->setTime(14, 0),
                'duration_minutes' => 60,
                'status' => 'Agendado',
                'notes' => null,
                'service_order_id' => 3,
            ],
            [
                'id' => 4,
                'client_id' => 6,
                'client_name' => 'Patrícia Rocha',
                'service' => 'Visita para avaliação',
                'address' => 'Av. Orosimbo Maia, 2100, apto 52',
                'starts_at' => $today->copy()->addDay()->setTime(9, 0),
                'duration_minutes' => 30,
                'status' => 'Agendado',
                'notes' => 'Primeiro atendimento. Avaliar ponto da instalação.',
                'service_order_id' => null,
                'booked_by_assistant' => true,
                'assistant_action' => self::ASSISTANT_BOOKED,
                'assistant_evidence' => 'Pode ser amanhã às 9h? Quero ver onde instalar o aparelho.',
                'assistant_acted_at' => Localization::now()->subHours(2),
                'assistant_reviewed_at' => null,
            ],
            [
                'id' => 5,
                'client_id' => 5,
                'client_name' => 'Marcos Silva',
                'service' => 'Limpeza de ar-condicionado',
                'address' => 'Rua Dom Pedro II, 33',
                'starts_at' => $today->copy()->subDays(5)->setTime(9, 0),
                'duration_minutes' => 60,
                'status' => 'Concluído',
                'notes' => null,
                'service_order_id' => null,
            ],
            [
                'id' => 6,
                'client_id' => 4,
                'client_name' => 'Juliana Mendes',
                'service' => 'Manutenção preventiva',
                'address' => 'Rua Barão de Jaguara, 1450',
                'starts_at' => $today->copy()->addDays(2)->setTime(10, 0),
                'duration_minutes' => 90,
                'status' => 'Agendado',
                'notes' => 'Conferir a garantia do último serviço.',
                'service_order_id' => null,
            ],
            [
                'id' => 7,
                'client_id' => 2,
                'client_name' => 'Fernanda Lima',
                'service' => 'Limpeza de ar-condicionado',
                'address' => 'Rua Conceição, 233 - Centro, Campinas - SP',
                'starts_at' => $today->copy()->addDays(3)->setTime(16, 0),
                'duration_minutes' => 60,
                'status' => 'Agendado',
                'notes' => 'Aparelho da loja. Atender depois das 16h.',
                'service_order_id' => null,
            ],
            [
                'id' => 8,
                'client_id' => 5,
                'client_name' => 'Marcos Silva',
                'service' => 'Manutenção preventiva',
                'address' => 'Rua Dom Pedro II, 33',
                'starts_at' => $today->copy()->addDay()->setTime(14, 0),
                'duration_minutes' => 90,
                'status' => 'Cancelado',
                'notes' => 'Cliente pediu para remarcar no mês que vem.',
                'service_order_id' => null,
            ],
        ];
    }
}
