<?php

namespace App\Support\Live;

use App\Models\Appointment;
use App\Models\Organization;
use App\Support\Demo\AppointmentRepository;
use App\Support\Demo\DemoStore;
use App\Support\Localization;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Compromissos da agenda da organização gravados no banco, no mesmo formato em array usado pelas telas.
 *
 * client_id é o contato do WhatsApp; service_order_id liga o compromisso à ordem de serviço real.
 * Os horários de trabalho ficam em organizations.working_hours. Os horários são gravados no fuso do sistema e lidos
 * no fuso da organização.
 */
class LiveAppointmentRepository extends AppointmentRepository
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
        return $this->organization->appointments()->orderBy('starts_at')->orderBy('id')->get()
            ->map(fn (Appointment $appointment): array => $this->toRecordArray($appointment))
            ->values();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(int $id): ?array
    {
        $appointment = $this->organization->appointments()->find($id);

        return $appointment === null ? null : $this->toRecordArray($appointment);
    }

    /**
     * @param  array<string, mixed>  $record
     * @return array<string, mixed>
     */
    public function save(array $record): array
    {
        $attributes = collect($record)->only((new Appointment)->getFillable())->except(['organization_id', 'contact_id'])->all();

        if (array_key_exists('client_id', $record)) {
            $attributes['contact_id'] = $record['client_id'];
        }

        $appointment = isset($record['id'])
            ? tap($this->organization->appointments()->findOrFail($record['id']))->update($attributes)
            : $this->organization->appointments()->create($attributes);

        return $this->toRecordArray($appointment->refresh());
    }

    public function delete(int $id): void
    {
        $this->organization->appointments()->whereKey($id)->delete();
    }

    protected function seed(): array
    {
        return [];
    }

    protected function storedWorkingHours(): array
    {
        return $this->organization->working_hours ?? [];
    }

    protected function storeWorkingHours(array $hours): void
    {
        $this->organization->update(['working_hours' => $hours]);
    }

    /**
     * Horário gravado (fuso do sistema) visto no fuso da organização, para a agenda contar "hoje" e os horários certos.
     */
    private function local(?CarbonInterface $date): ?CarbonInterface
    {
        return $date === null ? null : Localization::inOrganizationTimezone($date);
    }

    /**
     * @return array<string, mixed>
     */
    private function toRecordArray(Appointment $appointment): array
    {
        return [
            'id' => $appointment->id,
            'client_id' => $appointment->contact_id,
            'client_name' => $appointment->client_name,
            'service' => $appointment->service,
            'address' => $appointment->address,
            'starts_at' => $this->local($appointment->starts_at),
            'duration_minutes' => $appointment->duration_minutes,
            'status' => $appointment->status,
            'notes' => $appointment->notes,
            'service_order_id' => $appointment->service_order_id,
            'conversation_id' => $appointment->conversation_id,
            'booked_by_assistant' => $appointment->booked_by_assistant,
            'assistant_action' => $appointment->assistant_action,
            'assistant_evidence' => $appointment->assistant_evidence,
            'assistant_previous_starts_at' => $this->local($appointment->assistant_previous_starts_at),
            'assistant_previous_status' => $appointment->assistant_previous_status,
            'assistant_acted_at' => $this->local($appointment->assistant_acted_at),
            'assistant_reviewed_at' => $this->local($appointment->assistant_reviewed_at),
        ];
    }
}
