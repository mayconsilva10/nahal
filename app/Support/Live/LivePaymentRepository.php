<?php

namespace App\Support\Live;

use App\Models\Organization;
use App\Models\Payment;
use App\Support\Demo\DemoStore;
use App\Support\Demo\PaymentRepository;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Pagamentos da organização gravados no banco, no mesmo formato em array usado pelas telas.
 *
 * client_id é o contato do WhatsApp. Só aceita ordens de serviço da própria organização.
 */
class LivePaymentRepository extends PaymentRepository
{
    public function __construct(DemoStore $store, private Organization $organization)
    {
        parent::__construct($store);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function all(): Collection
    {
        return $this->organization->payments()->latest('paid_at')->latest('id')->get()
            ->map(fn (Payment $payment): array => $this->toRecordArray($payment))
            ->values();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(int $id): ?array
    {
        $payment = $this->organization->payments()->find($id);

        return $payment === null ? null : $this->toRecordArray($payment);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function forServiceOrder(int $serviceOrderId): Collection
    {
        return $this->organization->payments()
            ->where('service_order_id', $serviceOrderId)
            ->latest('paid_at')
            ->latest('id')
            ->get()
            ->map(fn (Payment $payment): array => $this->toRecordArray($payment))
            ->values();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function inMonth(CarbonInterface $month): Collection
    {
        return $this->organization->payments()
            ->whereBetween('paid_at', [$month->copy()->startOfMonth()->toDateString(), $month->copy()->endOfMonth()->toDateString()])
            ->latest('paid_at')
            ->latest('id')
            ->get()
            ->map(fn (Payment $payment): array => $this->toRecordArray($payment))
            ->values();
    }

    /**
     * @return array<int, float>
     */
    public function paidByServiceOrder(): array
    {
        return $this->organization->payments()
            ->whereNotNull('service_order_id')
            ->groupBy('service_order_id')
            ->selectRaw('service_order_id, SUM(amount) as total_paid')
            ->pluck('total_paid', 'service_order_id')
            ->map(fn (mixed $total): float => round((float) $total, 2))
            ->all();
    }

    /**
     * @param  array<string, mixed>  $record
     * @return array<string, mixed>
     */
    public function save(array $record): array
    {
        $attributes = collect($record)->only((new Payment)->getFillable())->except(['organization_id', 'contact_id'])->all();

        if (array_key_exists('client_id', $record)) {
            $attributes['contact_id'] = $record['client_id'];
        }

        if (isset($attributes['service_order_id'])) {
            $this->organization->serviceOrders()->findOrFail($attributes['service_order_id']);
        }

        $payment = isset($record['id'])
            ? tap($this->organization->payments()->findOrFail($record['id']))->update($attributes)
            : $this->organization->payments()->create($attributes);

        return $this->toRecordArray($payment->refresh());
    }

    public function delete(int $id): void
    {
        $this->organization->payments()->whereKey($id)->delete();
    }

    protected function seed(): array
    {
        return [];
    }

    /**
     * @return array<string, mixed>
     */
    private function toRecordArray(Payment $payment): array
    {
        return [
            'id' => $payment->id,
            'service_order_id' => $payment->service_order_id,
            'client_id' => $payment->contact_id,
            'client_name' => $payment->client_name,
            'amount' => (float) $payment->amount,
            'method' => $payment->method->value,
            'paid_at' => $payment->paid_at,
            'notes' => $payment->notes,
        ];
    }
}
