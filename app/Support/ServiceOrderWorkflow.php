<?php

namespace App\Support;

use App\Support\Demo\AppointmentRepository;
use App\Support\Demo\ServiceOrderRepository;
use Illuminate\Support\Collection;

/**
 * Mantém a ordem de serviço e os compromissos da agenda ligados a ela em acordo.
 *
 * Regras:
 * - Concluir a OS conclui os compromissos dela de hoje para trás e cancela os futuros (o horário fica livre).
 * - Cancelar a OS cancela os compromissos ainda abertos dela.
 * - Concluir o compromisso na agenda pergunta se a OS também terminou: se sim, a OS é concluída;
 *   se não, a OS fica "Em andamento" (o trabalho começou e continua).
 */
class ServiceOrderWorkflow
{
    public function __construct(
        private ServiceOrderRepository $serviceOrders,
        private AppointmentRepository $appointments,
    ) {}

    /**
     * Começa o serviço.
     *
     * @return array<string, mixed>
     */
    public function start(int $orderId): array
    {
        return $this->serviceOrders->start($orderId);
    }

    /**
     * Conclui a OS e acerta os compromissos ligados. Devolve o aviso para a tela.
     */
    public function complete(int $orderId, ?string $notes = null): string
    {
        $this->serviceOrders->complete($orderId, $notes);
        $notice = __('Serviço concluído. Ficou registrado no histórico do cliente.');
        $cancelled = 0;

        foreach ($this->openAppointments($orderId) as $appointment) {
            $action = in_array('complete', AppointmentRepository::availableActions($appointment), true) ? 'complete' : 'cancel';
            $this->appointments->changeStatus($appointment['id'], $action);
            $cancelled += $action === 'cancel' ? 1 : 0;
        }

        if ($cancelled > 0) {
            $notice .= ' '.($cancelled === 1 ? __('O compromisso futuro desta ordem foi cancelado e o horário ficou livre.') : __('Os compromissos futuros desta ordem foram cancelados.'));
        }

        return $notice;
    }

    /**
     * Cancela a OS e os compromissos abertos dela. Devolve o aviso para a tela.
     */
    public function cancel(int $orderId, ?string $reason = null): string
    {
        $this->serviceOrders->cancel($orderId, $reason);
        $appointments = $this->openAppointments($orderId);

        foreach ($appointments as $appointment) {
            $this->appointments->changeStatus($appointment['id'], 'cancel');
        }

        return __('Ordem de serviço cancelada.').($appointments->isNotEmpty() ? ' '.__('O horário na agenda ficou livre.') : '');
    }

    /**
     * Reabre uma OS cancelada (volta a esperar uma data).
     *
     * @return array<string, mixed>
     */
    public function reopen(int $orderId): array
    {
        return $this->serviceOrders->reopen($orderId);
    }

    /**
     * Marca o compromisso como feito e acerta a OS ligada. Devolve o aviso para a tela.
     */
    public function completeAppointment(int $appointmentId, bool $alsoCompleteOrder): string
    {
        $appointment = $this->appointments->changeStatus($appointmentId, 'complete');
        $order = $this->linkedOpenOrder($appointment);

        if ($order === null) {
            return __('Atendimento marcado como feito.');
        }

        if ($order['status'] !== 'Em andamento') {
            $this->serviceOrders->start($order['id']);
        }

        if ($alsoCompleteOrder) {
            $this->serviceOrders->complete($order['id'], null, 'Concluído pela agenda.');

            return __('Atendimento feito e ordem de serviço #:id concluída. Se quiser, junte fotos e observações nela.', ['id' => $order['id']]);
        }

        return __('Atendimento marcado como feito. A ordem de serviço #:id continua em andamento.', ['id' => $order['id']]);
    }

    /**
     * Ordem de serviço ligada ao compromisso que ainda não terminou.
     *
     * @param  array<string, mixed>  $appointment
     * @return array<string, mixed>|null
     */
    public function linkedOpenOrder(array $appointment): ?array
    {
        $orderId = $appointment['service_order_id'] ?? null;
        $order = $orderId ? $this->serviceOrders->find($orderId) : null;

        return $order !== null && in_array($order['status'], ServiceOrderRepository::OPEN_STATUSES, true) ? $order : null;
    }

    /**
     * Compromissos da OS que ainda não aconteceram (Agendado ou Confirmado).
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function openAppointments(int $orderId): Collection
    {
        return $this->appointments->forServiceOrder($orderId)
            ->whereIn('status', ['Agendado', 'Confirmado'])
            ->values();
    }
}
