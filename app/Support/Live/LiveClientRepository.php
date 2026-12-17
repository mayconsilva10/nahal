<?php

namespace App\Support\Live;

use App\Models\Contact;
use App\Models\Organization;
use App\Support\Demo\ClientRepository;
use App\Support\Demo\DemoStore;
use Illuminate\Support\Collection;

/**
 * Clientes da organização gravados no banco: os contatos do WhatsApp já salvos (com nome).
 *
 * Contatos que só mandaram mensagem ainda são "contato novo" na tela Mensagens e não aparecem aqui até serem
 * salvos. Cadastrar à mão um cliente cujo número já escreveu aproveita o mesmo contato (e as conversas dele).
 */
class LiveClientRepository extends ClientRepository
{
    /**
     * Campos do cadastro que o prestador (ou o assistente) preenche.
     */
    private const EDITABLE_FIELDS = ['name', 'email', 'address', 'neighborhood', 'city', 'other_addresses', 'interest', 'status', 'notes'];

    public function __construct(DemoStore $store, private Organization $organization)
    {
        parent::__construct($store);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function all(): Collection
    {
        return $this->organization->contacts()
            ->whereNotNull('name')
            ->orderBy('name')
            ->get()
            ->map(fn (Contact $contact): array => $this->toRecordArray($contact))
            ->values();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(int $id): ?array
    {
        $contact = $this->organization->contacts()->whereNotNull('name')->find($id);

        return $contact === null ? null : $this->toRecordArray($contact);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByPhone(string $phone, ?int $exceptId = null): ?array
    {
        $contact = $this->organization->contacts()
            ->whereNotNull('name')
            ->whereIn('wa_id', Contact::waIdCandidates($phone))
            ->when($exceptId !== null, fn ($query) => $query->whereKeyNot($exceptId))
            ->first();

        return $contact === null ? null : $this->toRecordArray($contact);
    }

    /**
     * @param  array<string, mixed>  $record
     * @return array<string, mixed>
     */
    public function save(array $record): array
    {
        $attributes = collect($record)
            ->only([...self::EDITABLE_FIELDS, 'last_contact_at', 'assistant_filled', 'assistant_suggestions'])
            ->all();

        $candidates = isset($record['phone']) ? Contact::waIdCandidates((string) $record['phone']) : [];

        if (isset($record['id'])) {
            $contact = $this->organization->contacts()->findOrFail($record['id']);

            if ($candidates !== [] && ! in_array($contact->wa_id, $candidates, true)) {
                $attributes['wa_id'] = $candidates[0];
            }

            // Campo mudado à mão deixa de ser "anotado pelo assistente".
            if (! array_key_exists('assistant_filled', $attributes) && $contact->assistant_filled) {
                $attributes['assistant_filled'] = collect($contact->assistant_filled)
                    ->reject(fn (array $mark, string $field): bool => array_key_exists($field, $attributes) && $attributes[$field] !== $contact->{$field})
                    ->all() ?: null;
            }

            $contact->update($attributes);

            return $this->toRecordArray($contact->refresh());
        }

        // O número pode já ter escrito pelo WhatsApp: o contato existente vira cliente.
        $contact = $this->organization->contacts()->whereIn('wa_id', $candidates)->first()
            ?? $this->organization->contacts()->make(['wa_id' => $candidates[0] ?? '']);

        $contact->fill($attributes)->save();

        return $this->toRecordArray($contact->refresh());
    }

    /**
     * Não apaga o contato (as conversas continuam): ele só deixa de ser cliente salvo.
     */
    public function delete(int $id): void
    {
        $this->organization->contacts()->whereKey($id)->update(['name' => null]);
    }

    protected function seed(): array
    {
        return [];
    }

    /**
     * @return array<string, mixed>
     */
    private function toRecordArray(Contact $contact): array
    {
        return [
            'id' => $contact->id,
            'name' => $contact->displayName(),
            'phone' => $contact->formattedPhone(),
            'email' => $contact->email,
            'address' => $contact->address,
            'neighborhood' => $contact->neighborhood,
            'city' => $contact->city,
            'other_addresses' => $contact->other_addresses ?? [],
            'interest' => $contact->interest,
            'status' => $contact->status,
            'notes' => $contact->notes,
            'last_contact_at' => $contact->last_contact_at,
            'created_at' => $contact->created_at,
            'assistant_filled' => $contact->assistant_filled ?? [],
            'assistant_suggestions' => $contact->assistant_suggestions ?? [],
        ];
    }
}
