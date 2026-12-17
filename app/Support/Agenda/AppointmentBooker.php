<?php

namespace App\Support\Agenda;

use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Organization;
use App\Models\Service;
use App\Support\Demo\AppointmentRepository;
use App\Support\Demo\AssistantSettingsRepository;
use App\Support\Demo\ClientRepository;
use App\Support\Demo\ServiceOrderRepository;
use App\Support\Formatter;
use App\Support\Live\LiveAppointmentRepository;
use App\Support\Live\LiveServiceOrderRepository;
use App\Support\Localization;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Agenda nas conversas do WhatsApp: o assistente marca, remarca e desmarca horários sozinho
 * (permissão "Marcar horários na sua agenda"), só nos horários livres do expediente.
 *
 * Tudo o que ele faz fica marcado no compromisso (com a frase do cliente) e aparece para o prestador
 * no Início, na Agenda e no compromisso até ele conferir ou desfazer.
 *
 * Horário pedido que não está livre não é marcado: o cliente recebe outros horários livres.
 */
class AppointmentBooker
{
    public const NONE = 'none';

    public const BOOK = 'book';

    public const RESCHEDULE = 'reschedule';

    public const CANCEL = 'cancel';

    public const ACTIONS = [self::NONE, self::BOOK, self::RESCHEDULE, self::CANCEL];

    /**
     * Resultado de record(): o que aconteceu na agenda.
     */
    public const BOOKED = 'booked';

    public const RESCHEDULED = 'rescheduled';

    public const CANCELLED = 'cancelled';

    public const UNAVAILABLE = 'unavailable';

    public const IGNORED = 'none';

    /**
     * Quantos dias à frente o assistente enxerga (e oferece) horários livres.
     */
    public const DAYS_AHEAD = 14;

    /**
     * Quantos horários livres são oferecidos quando o pedido do cliente não cabe na agenda.
     */
    private const ALTERNATIVES = 3;

    private const EVIDENCE_LIMIT = 300;

    /**
     * Instruções acrescentadas ao assistente quando ele pode mexer na agenda.
     */
    public const INSTRUCTIONS = 'Agenda: você pode marcar, remarcar e desmarcar horários na agenda do prestador (veja "Agenda"). '
        .'Preencha "appointment": "book" só quando o cliente escolheu claramente um dia e um horário que cabem nos horários livres listados '
        .'e já se sabe qual é o serviço; "reschedule" quando o cliente pediu claramente para mudar um compromisso dele (informe "appointment_id") '
        .'para um dia e horário livres; "cancel" quando ele pediu claramente para desmarcar (informe "appointment_id"); '
        .'"none" em todos os outros casos, inclusive enquanto ainda estão combinando. '
        .'Nunca marque fora dos horários livres: se o cliente pedir um horário ocupado ou fora do expediente, use "none" e ofereça até 3 horários livres próximos. '
        .'Se faltar o dia, o horário ou o serviço, pergunte. Se o endereço do atendimento não estiver no cadastro, pergunte antes de marcar. '
        .'Em "date" use dd/mm/aaaa, em "time" HH:MM (24 horas), em "service" o nome do serviço cadastrado (ou o que o cliente pediu), '
        .'em "address" o endereço do atendimento (ou texto vazio) e em "client_words" a frase do cliente que mostra a escolha. '
        .'Ao marcar ou remarcar, devolva "action": "reply" confirmando o serviço, o dia da semana, a data e o horário (ex.: "Prontinho, marquei sua limpeza para quarta, 16/12, às 10h."); '
        .'ao desmarcar, confirme o cancelamento e se coloque à disposição para marcar outro dia. Não peça atendimento humano só para marcar horário.';

    public function __construct(
        private AppointmentRepository $appointments,
        private ServiceOrderRepository $serviceOrders,
    ) {}

    /**
     * Agenda de uma organização real (usado pelo assistente das conversas, fora das telas).
     */
    public static function forOrganization(Organization $organization): self
    {
        return new self(
            app()->make(LiveAppointmentRepository::class, ['organization' => $organization]),
            app()->make(LiveServiceOrderRepository::class, ['organization' => $organization]),
        );
    }

    /**
     * O prestador deixou o assistente marcar horários.
     */
    public static function isAllowed(Organization $organization): bool
    {
        return AssistantSettingsRepository::resolve($organization->assistant_permissions ?? [])['schedule'];
    }

    /**
     * Agenda como aparece no contexto da IA: expediente, horários livres, compromissos e serviço aprovado do cliente.
     */
    public function describe(Contact $contact): string
    {
        $lines = [
            '## Agenda (para marcar horário)',
            'Horários de trabalho: '.$this->appointments->workingHoursSummary().'.',
            'Sem duração cadastrada, um atendimento leva 1 hora. Os horários livres já descontam os compromissos marcados.',
            'Horários livres nos próximos dias:',
        ];

        $freeDays = 0;
        $day = CarbonImmutable::today(Localization::organizationTimezone());

        for ($offset = 0; $offset < self::DAYS_AHEAD; $offset++) {
            $windows = $this->appointments->freeWindows($day->addDays($offset));

            if ($windows === []) {
                continue;
            }

            $freeDays++;
            $lines[] = '- '.Formatter::weekday($day->addDays($offset)).', '.$day->addDays($offset)->format('d/m/Y').': '
                .collect($windows)->map(fn (array $window): string => 'das '.Formatter::time($window['start']).' às '.Formatter::time($window['end']))->implode(', ');
        }

        if ($freeDays === 0) {
            $lines[] = '- Nenhum horário livre: não marque; diga que vai confirmar com o responsável.';
        }

        $upcoming = $this->clientAppointments($contact);
        $lines[] = 'Compromissos deste cliente:';

        if ($upcoming === []) {
            $lines[] = '- nenhum';
        }

        foreach ($upcoming as $appointment) {
            $lines[] = "- [appointment_id {$appointment['id']}] ".Formatter::weekday($appointment['starts_at']).', '.Formatter::dateTime($appointment['starts_at'])
                .' — '.$appointment['service'].' ('.$appointment['status'].')';
        }

        $order = $this->orderAwaitingDate($contact);

        if ($order !== null) {
            $lines[] = "Serviço aprovado esperando data: {$order['service']} (ordem de serviço #{$order['id']}).";
        }

        $address = $this->contactAddress($contact);
        $lines[] = 'Endereço no cadastro do cliente: '.($address !== '' ? $address : 'não informado').'.';

        return implode("\n", $lines);
    }

    /**
     * Esquema da resposta da IA.
     *
     * @return array<string, mixed>
     */
    public static function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'action' => ['type' => 'string', 'enum' => self::ACTIONS],
                'appointment_id' => ['type' => 'integer'],
                'date' => ['type' => 'string'],
                'time' => ['type' => 'string'],
                'service' => ['type' => 'string'],
                'address' => ['type' => 'string'],
                'client_words' => ['type' => 'string'],
            ],
            'required' => ['action', 'date', 'time', 'service', 'address', 'client_words'],
        ];
    }

    /**
     * Aplica na agenda o que a IA leu na conversa.
     *
     * Devolve o que aconteceu ("status"), o aviso para o prestador ("note") e, quando o horário pedido
     * não estava livre, a resposta que vai para o cliente no lugar da resposta da IA ("reply") e se o
     * prestador precisa assumir por falta de horário livre ("needs_provider").
     *
     * @param  array<string, mixed>  $answer
     * @return array{status: string, note: string, reply: string|null, needs_provider: bool, appointment: array<string, mixed>|null}
     */
    public function record(Conversation $conversation, Message $message, array $answer): array
    {
        $action = in_array($answer['action'] ?? null, self::ACTIONS, true) ? $answer['action'] : self::NONE;
        $contact = $conversation->contact;
        $evidence = Str::limit(trim((string) ($answer['client_words'] ?? '')), self::EVIDENCE_LIMIT, '');
        $evidence = $evidence !== '' ? $evidence : Str::limit((string) ($message->body ?: $message->media_text), self::EVIDENCE_LIMIT, '');

        return match ($action) {
            self::BOOK => $this->book($conversation, $contact, $answer, $evidence),
            self::RESCHEDULE => $this->reschedule($conversation, $contact, $answer, $evidence),
            self::CANCEL => $this->cancel($conversation, $contact, $answer, $evidence),
            default => self::nothing(),
        };
    }

    /**
     * Desfaz o que o assistente fez: marcação vira cancelada, remarcação volta ao horário anterior,
     * desmarcação volta a valer. A ordem de serviço ligada acompanha. Devolve o aviso para o prestador.
     */
    public function undo(int $id): string
    {
        $appointment = $this->appointments->findOrFail($id);

        if (! AppointmentRepository::awaitsReview($appointment) && empty($appointment['booked_by_assistant'])) {
            throw new InvalidArgumentException('Este compromisso não foi mexido pelo assistente.');
        }

        $firstName = strtok($appointment['client_name'], ' ');
        $orderId = $appointment['service_order_id'] ?? null;
        $reviewed = ['id' => $id, 'assistant_action' => AppointmentRepository::ASSISTANT_UNDONE, 'assistant_reviewed_at' => now()];

        switch ($appointment['assistant_action'] ?? null) {
            case AppointmentRepository::ASSISTANT_BOOKED:
                $this->appointments->save([...$reviewed, 'status' => 'Cancelado']);
                $this->unscheduleOrder($orderId);

                return __('Horário desmarcado. Avise :name pela conversa.', ['name' => $firstName]);

            case AppointmentRepository::ASSISTANT_RESCHEDULED:
                $previous = $appointment['assistant_previous_starts_at'] ?? null;

                if (! $previous instanceof CarbonInterface) {
                    throw new InvalidArgumentException('O horário anterior não foi guardado.');
                }

                $this->appointments->save([...$reviewed, 'starts_at' => $previous, 'status' => $appointment['assistant_previous_status'] ?? 'Agendado']);
                $this->scheduleOrder($orderId, $previous);

                return __('O compromisso voltou para :when. Avise :name pela conversa.', ['when' => Formatter::dayAndTime($previous), 'name' => $firstName]);

            case AppointmentRepository::ASSISTANT_CANCELLED:
                $this->appointments->save([...$reviewed, 'status' => $appointment['assistant_previous_status'] ?? 'Agendado']);
                $this->scheduleOrder($orderId, $appointment['starts_at']);

                return __('O compromisso voltou a valer. Avise :name pela conversa.', ['name' => $firstName]);

            default:
                throw new InvalidArgumentException('Não há nada para desfazer neste compromisso.');
        }
    }

    /**
     * Aviso curto do que o assistente fez, para o prestador.
     *
     * @param  array<string, mixed>  $appointment
     */
    public static function describeAction(array $appointment): string
    {
        $when = Formatter::dayAndTime($appointment['starts_at']);

        return match ($appointment['assistant_action'] ?? null) {
            AppointmentRepository::ASSISTANT_BOOKED => __('O assistente marcou :service para :when.', ['service' => $appointment['service'], 'when' => $when]),
            AppointmentRepository::ASSISTANT_RESCHEDULED => ($appointment['assistant_previous_starts_at'] ?? null) instanceof CarbonInterface
                ? __('O assistente remarcou :service para :when (era :previous).', ['service' => $appointment['service'], 'when' => $when, 'previous' => Formatter::dayAndTime($appointment['assistant_previous_starts_at'])])
                : __('O assistente remarcou :service para :when.', ['service' => $appointment['service'], 'when' => $when]),
            AppointmentRepository::ASSISTANT_CANCELLED => __('O assistente desmarcou :service de :when, a pedido do cliente.', ['service' => $appointment['service'], 'when' => $when]),
            default => '',
        };
    }

    /**
     * @param  array<string, mixed>  $answer
     * @return array{status: string, note: string, reply: string|null, needs_provider: bool, appointment: array<string, mixed>|null}
     */
    private function book(Conversation $conversation, Contact $contact, array $answer, string $evidence): array
    {
        $order = $this->orderAwaitingDate($contact);
        $service = trim((string) ($answer['service'] ?? '')) ?: ($order['service'] ?? '');
        $duration = $this->durationFor($conversation->organization, $service);
        $startsAt = $this->parseStart($answer);

        if ($service === '' || $startsAt === null) {
            return self::nothing();
        }

        // A IA repetiu uma marcação que já existe (o cliente confirmou de novo): nada muda.
        $alreadyBooked = collect($this->clientAppointments($contact))
            ->contains(fn (array $appointment): bool => $appointment['starts_at']->equalTo($startsAt));

        if ($alreadyBooked) {
            return self::nothing();
        }

        if (! $this->isFree($startsAt, $duration)) {
            return $this->unavailable($startsAt, $duration);
        }

        $address = collect([trim((string) ($answer['address'] ?? '')), (string) ($order['address'] ?? ''), $this->contactAddress($contact)])
            ->first(fn (string $candidate): bool => $candidate !== '');
        $appointment = $this->appointments->save([
            'client_id' => $contact->id,
            'client_name' => $contact->displayName(),
            'service' => Str::limit($service, 120, ''),
            'address' => $address === null ? null : Str::limit($address, 250, ''),
            'starts_at' => $startsAt,
            'duration_minutes' => $duration,
            'status' => 'Agendado',
            'notes' => null,
            'service_order_id' => $order['id'] ?? null,
            'conversation_id' => $conversation->id,
            ...$this->assistantFields(AppointmentRepository::ASSISTANT_BOOKED, $evidence),
        ]);

        $this->scheduleOrder($order['id'] ?? null, $startsAt);

        return ['status' => self::BOOKED, 'note' => self::describeAction($appointment).' '.__('Confira na Agenda.'), 'reply' => null, 'needs_provider' => false, 'appointment' => $appointment];
    }

    /**
     * @param  array<string, mixed>  $answer
     * @return array{status: string, note: string, reply: string|null, needs_provider: bool, appointment: array<string, mixed>|null}
     */
    private function reschedule(Conversation $conversation, Contact $contact, array $answer, string $evidence): array
    {
        $appointment = $this->clientAppointment($contact, $answer);
        $startsAt = $this->parseStart($answer);

        if ($appointment === null || $startsAt === null || $startsAt->equalTo($appointment['starts_at'])) {
            return self::nothing();
        }

        $duration = (int) $appointment['duration_minutes'];

        if (! $this->isFree($startsAt, $duration, $appointment['id'])) {
            return $this->unavailable($startsAt, $duration, $appointment['id']);
        }

        $saved = $this->appointments->save([
            'id' => $appointment['id'],
            'starts_at' => $startsAt,
            'status' => 'Agendado',
            'conversation_id' => $conversation->id,
            ...$this->assistantFields(AppointmentRepository::ASSISTANT_RESCHEDULED, $evidence),
            'assistant_previous_starts_at' => $appointment['starts_at'],
            'assistant_previous_status' => $appointment['status'],
        ]);

        $this->scheduleOrder($appointment['service_order_id'] ?? null, $startsAt);

        return ['status' => self::RESCHEDULED, 'note' => self::describeAction($saved).' '.__('Confira na Agenda.'), 'reply' => null, 'needs_provider' => false, 'appointment' => $saved];
    }

    /**
     * @param  array<string, mixed>  $answer
     * @return array{status: string, note: string, reply: string|null, needs_provider: bool, appointment: array<string, mixed>|null}
     */
    private function cancel(Conversation $conversation, Contact $contact, array $answer, string $evidence): array
    {
        $appointment = $this->clientAppointment($contact, $answer);

        if ($appointment === null) {
            return self::nothing();
        }

        $saved = $this->appointments->save([
            'id' => $appointment['id'],
            'status' => 'Cancelado',
            'conversation_id' => $conversation->id,
            ...$this->assistantFields(AppointmentRepository::ASSISTANT_CANCELLED, $evidence),
            'assistant_previous_starts_at' => null,
            'assistant_previous_status' => $appointment['status'],
        ]);

        $this->unscheduleOrder($appointment['service_order_id'] ?? null);

        return ['status' => self::CANCELLED, 'note' => self::describeAction($saved).' '.__('Confira na Agenda.'), 'reply' => null, 'needs_provider' => false, 'appointment' => $saved];
    }

    /**
     * O horário pedido não está livre: o cliente recebe os próximos horários livres (ou o prestador é chamado, se não houver).
     *
     * @return array{status: string, note: string, reply: string|null, needs_provider: bool, appointment: array<string, mixed>|null}
     */
    private function unavailable(CarbonInterface $requested, int $duration, ?int $ignoreId = null): array
    {
        $alternatives = $this->alternatives($requested, $duration, $ignoreId);
        $locale = Localization::assistantLocale();
        $note = __('O cliente pediu :when, mas esse horário não está livre na agenda.', ['when' => Formatter::dayAndTime($requested)], $locale);

        if ($alternatives === []) {
            return [
                'status' => self::UNAVAILABLE,
                'note' => $note.' '.__('Não há outro horário livre nos próximos dias.', [], $locale),
                'reply' => __('Esse horário não está livre e não encontrei outro horário vago nos próximos dias. Vou confirmar com o responsável e já te retorno.', [], $locale),
                'needs_provider' => true,
                'appointment' => null,
            ];
        }

        $options = collect($alternatives)->map(fn (CarbonInterface $slot): string => Formatter::dayAndTime($slot));
        $list = $options->count() > 1 ? $options->slice(0, -1)->implode(', ').' '.__('ou', [], $locale).' '.$options->last() : $options->first();

        return [
            'status' => self::UNAVAILABLE,
            'note' => $note.' '.__('Ofereci outros horários livres.', [], $locale),
            'reply' => __('Esse horário não está livre. Tenho :options. Qual fica melhor para você?', ['options' => $list], $locale),
            'needs_provider' => false,
            'appointment' => null,
        ];
    }

    /**
     * Próximos horários livres a partir do dia pedido (nunca antes de agora).
     *
     * @return list<CarbonInterface>
     */
    private function alternatives(CarbonInterface $requested, int $duration, ?int $ignoreId): array
    {
        $day = Localization::inOrganizationTimezone(CarbonImmutable::parse($requested))->startOfDay()->max(CarbonImmutable::today(Localization::organizationTimezone()));
        $slots = [];

        for ($offset = 0; $offset < self::DAYS_AHEAD && count($slots) < self::ALTERNATIVES; $offset++) {
            $date = $day->addDays($offset);

            foreach ($this->appointments->freeSlots($date, $duration, $ignoreId, self::ALTERNATIVES - count($slots)) as $time) {
                $slots[] = CarbonImmutable::parse($date->toDateString().' '.$time, Localization::organizationTimezone());
            }
        }

        return $slots;
    }

    private function isFree(CarbonInterface $startsAt, int $duration, ?int $ignoreId = null): bool
    {
        return $startsAt->greaterThan(now())
            && $startsAt->lessThanOrEqualTo(now()->addDays(self::DAYS_AHEAD * 4))
            && $this->appointments->isWithinWorkingHours($startsAt, $duration)
            && $this->appointments->conflictsFor($startsAt, $duration, $ignoreId)->isEmpty();
    }

    /**
     * @param  array<string, mixed>  $answer
     */
    private function parseStart(array $answer): ?CarbonImmutable
    {
        $date = trim((string) ($answer['date'] ?? ''));
        $time = str_replace(['h', 'H'], ':', trim((string) ($answer['time'] ?? '')));
        $time = preg_match('/^\d{1,2}:$/', $time) ? $time.'00' : $time;

        if (! preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $date) || ! preg_match('/^\d{1,2}:\d{2}$/', $time)) {
            return null;
        }

        try {
            $startsAt = CarbonImmutable::createFromFormat('!d/m/Y G:i', $date.' '.$time, Localization::organizationTimezone());
        } catch (\Throwable) {
            return null;
        }

        return $startsAt instanceof CarbonImmutable && $startsAt->format('d/m/Y') === $date ? $startsAt : null;
    }

    /**
     * Duração do serviço cadastrado com esse nome (sem cadastro ou sem duração = 1 hora).
     */
    private function durationFor(Organization $organization, string $service): int
    {
        $match = $organization->services()->get(['name', 'duration'])
            ->first(fn (Service $candidate): bool => mb_strtolower(trim($candidate->name)) === mb_strtolower($service));

        return AppointmentRepository::minutesFromServiceDuration($match?->duration);
    }

    /**
     * Compromissos do cliente de hoje em diante que ainda valem (para remarcar ou desmarcar).
     *
     * @return list<array<string, mixed>>
     */
    private function clientAppointments(Contact $contact): array
    {
        return $this->appointments->upcoming(PHP_INT_MAX)
            ->where('client_id', $contact->id)
            ->filter(fn (array $appointment): bool => $appointment['starts_at']->greaterThan(now()))
            ->values()
            ->all();
    }

    /**
     * Compromisso do cliente indicado pela IA (ou o único que ele tem, se a IA não informou qual).
     *
     * @param  array<string, mixed>  $answer
     * @return array<string, mixed>|null
     */
    private function clientAppointment(Contact $contact, array $answer): ?array
    {
        $appointments = collect($this->clientAppointments($contact))
            ->filter(fn (array $appointment): bool => in_array($appointment['status'], ['Agendado', 'Confirmado'], true));
        $id = (int) ($answer['appointment_id'] ?? 0);

        if ($id > 0) {
            return $appointments->firstWhere('id', $id);
        }

        return $appointments->count() === 1 ? $appointments->first() : null;
    }

    /**
     * Ordem de serviço aprovada do cliente que ainda espera uma data.
     *
     * @return array<string, mixed>|null
     */
    private function orderAwaitingDate(Contact $contact): ?array
    {
        return $this->serviceOrders->withoutDate()->firstWhere('client_id', $contact->id);
    }

    private function contactAddress(Contact $contact): string
    {
        return ClientRepository::fullAddress($contact->only(['address', 'neighborhood', 'city']));
    }

    private function scheduleOrder(?int $orderId, CarbonInterface $startsAt): void
    {
        $order = $orderId ? $this->serviceOrders->find($orderId) : null;

        if ($order !== null && in_array($order['status'], ['Aguardando execução', 'Agendado'], true)) {
            $this->serviceOrders->schedule($orderId, $startsAt);
        }
    }

    private function unscheduleOrder(?int $orderId): void
    {
        if ($orderId && $this->serviceOrders->find($orderId) !== null) {
            $this->serviceOrders->unschedule($orderId);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function assistantFields(string $action, string $evidence): array
    {
        return [
            'booked_by_assistant' => true,
            'assistant_action' => $action,
            'assistant_evidence' => $evidence !== '' ? $evidence : null,
            'assistant_acted_at' => now(),
            'assistant_reviewed_at' => null,
        ];
    }

    /**
     * @return array{status: string, note: string, reply: string|null, needs_provider: bool, appointment: array<string, mixed>|null}
     */
    private static function nothing(): array
    {
        return ['status' => self::IGNORED, 'note' => '', 'reply' => null, 'needs_provider' => false, 'appointment' => null];
    }
}
