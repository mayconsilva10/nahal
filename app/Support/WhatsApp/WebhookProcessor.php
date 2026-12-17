<?php

namespace App\Support\WhatsApp;

use App\Enums\MessageDirection;
use App\Enums\MessageStatus;
use App\Jobs\SuggestConversationReply;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\WhatsAppAccount;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Interpreta o corpo de um webhook da Cloud API: grava mensagens recebidas (e pede a sugestão do assistente) e atualiza status de entrega.
 *
 * Cada evento é associado à organização pelo phone_number_id. Eventos repetidos (mesmo wamid) são ignorados.
 */
class WebhookProcessor
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function process(array $payload): void
    {
        if (($payload['object'] ?? null) !== 'whatsapp_business_account') {
            return;
        }

        foreach (Arr::wrap($payload['entry'] ?? []) as $entry) {
            foreach (Arr::wrap($entry['changes'] ?? []) as $change) {
                if (($change['field'] ?? null) === 'messages' && is_array($change['value'] ?? null)) {
                    $this->processChange($change['value']);
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>  $value
     */
    private function processChange(array $value): void
    {
        $phoneNumberId = (string) data_get($value, 'metadata.phone_number_id', '');
        $account = WhatsAppAccount::query()->where('phone_number_id', $phoneNumberId)->first();

        if ($account === null) {
            Log::warning('Webhook do WhatsApp para um número não cadastrado.', ['phone_number_id' => $phoneNumberId]);

            return;
        }

        $profileNames = collect(Arr::wrap($value['contacts'] ?? []))
            ->mapWithKeys(fn (array $contact): array => [(string) ($contact['wa_id'] ?? '') => data_get($contact, 'profile.name')]);

        foreach (Arr::wrap($value['messages'] ?? []) as $incoming) {
            $this->storeInbound($account, $incoming, $profileNames->get((string) ($incoming['from'] ?? '')));
        }

        foreach (Arr::wrap($value['statuses'] ?? []) as $status) {
            $this->updateStatus($status);
        }
    }

    /**
     * @param  array<string, mixed>  $incoming
     */
    private function storeInbound(WhatsAppAccount $account, array $incoming, ?string $profileName): void
    {
        $messageId = (string) ($incoming['id'] ?? '');
        $from = (string) ($incoming['from'] ?? '');

        if ($messageId === '' || $from === '' || Message::query()->where('wa_message_id', $messageId)->exists()) {
            return;
        }

        $sentAt = isset($incoming['timestamp']) ? $this->dateFrom($incoming['timestamp']) : now();

        try {
            $message = DB::transaction(function () use ($account, $incoming, $profileName, $messageId, $from, $sentAt): Message {
                $contact = Contact::query()->firstOrCreate(
                    ['organization_id' => $account->organization_id, 'wa_id' => $from],
                    ['profile_name' => $profileName],
                );

                if ($profileName !== null && $contact->profile_name !== $profileName) {
                    $contact->update(['profile_name' => $profileName]);
                }

                $conversation = Conversation::query()->firstOrCreate([
                    'whatsapp_account_id' => $account->id,
                    'contact_id' => $contact->id,
                ], [
                    'organization_id' => $account->organization_id,
                ]);

                $message = $conversation->messages()->create([
                    'direction' => MessageDirection::Inbound,
                    'wa_message_id' => $messageId,
                    'type' => (string) ($incoming['type'] ?? 'unknown'),
                    'body' => $this->bodyOf($incoming),
                    'payload' => $incoming,
                    'status' => MessageStatus::Received,
                    'sent_at' => $sentAt,
                ]);

                $conversation->forceFill([
                    'last_inbound_at' => $this->latest($conversation->last_inbound_at, $sentAt),
                    'last_message_at' => $this->latest($conversation->last_message_at, $sentAt),
                    'unread_count' => $conversation->unread_count + 1,
                ])->save();

                return $message;
            });
        } catch (UniqueConstraintViolationException) {
            // Mesmo evento processado em paralelo por outra tentativa: já está salvo.
            return;
        }

        if ($message->type !== 'reaction') {
            SuggestConversationReply::dispatch($message)->delay(now()->addSeconds(SuggestConversationReply::DELAY_SECONDS));
        }
    }

    /**
     * @param  array<string, mixed>  $status
     */
    private function updateStatus(array $status): void
    {
        $newStatus = MessageStatus::tryFrom((string) ($status['status'] ?? ''));
        $message = Message::query()
            ->where('wa_message_id', (string) ($status['id'] ?? ''))
            ->where('direction', MessageDirection::Outbound)
            ->first();

        if ($newStatus === null || $message === null || $newStatus->rank() <= $message->status->rank()) {
            return;
        }

        $message->update([
            'status' => $newStatus,
            'error' => $newStatus === MessageStatus::Failed ? Arr::wrap($status['errors'] ?? []) : $message->error,
            'status_updated_at' => isset($status['timestamp']) ? $this->dateFrom($status['timestamp']) : now(),
        ]);
    }

    /**
     * Texto legível da mensagem, conforme o tipo.
     *
     * @param  array<string, mixed>  $incoming
     */
    private function bodyOf(array $incoming): ?string
    {
        return match ($incoming['type'] ?? null) {
            'text' => data_get($incoming, 'text.body'),
            'button' => data_get($incoming, 'button.text'),
            'interactive' => data_get($incoming, 'interactive.button_reply.title') ?? data_get($incoming, 'interactive.list_reply.title'),
            'image', 'video', 'document' => data_get($incoming, "{$incoming['type']}.caption"),
            'reaction' => data_get($incoming, 'reaction.emoji'),
            'location' => data_get($incoming, 'location.name') ?? data_get($incoming, 'location.address'),
            default => null,
        };
    }

    /**
     * Timestamps da Meta são Unix (UTC); converte para o fuso do app antes de gravar.
     */
    private function dateFrom(int|string $timestamp): Carbon
    {
        return Carbon::createFromTimestamp((int) $timestamp, config('app.timezone'));
    }

    private function latest(?Carbon $current, Carbon $candidate): Carbon
    {
        return $current !== null && $current->greaterThan($candidate) ? $current : $candidate;
    }
}
