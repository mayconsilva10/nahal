<?php

namespace App\Support\WhatsApp;

use App\Enums\MessageDirection;
use App\Enums\MessageStatus;
use App\Enums\UsageEventType;
use App\Models\Conversation;
use App\Models\Message;
use App\Support\Localization;
use App\Support\UsageMeter;
use Illuminate\Http\UploadedFile;
use InvalidArgumentException;

/**
 * Envia mensagens numa conversa e registra o resultado: livres (só com a janela de 24 h aberta) ou templates
 * aprovados pela Meta (a qualquer momento, no idioma do assistente da organização).
 */
class MessageSender
{
    public function __construct(
        private CloudApiClient $client,
        private MessageMedia $media,
        private UsageMeter $usageMeter,
    ) {}

    /**
     * Registra a mensagem como pendente, envia e marca como enviada ou com falha.
     *
     * @param  bool  $sentByAssistant  Resposta automática do assistente (Modo Copiloto), não do prestador.
     * @param  bool  $sentBySystem  Mensagem montada pelo sistema em nome do prestador (orçamento, lembrete).
     *
     * @throws ServiceWindowClosed
     */
    public function sendText(Conversation $conversation, string $body, bool $sentByAssistant = false, bool $sentBySystem = false): Message
    {
        $this->ensureWindowIsOpen($conversation);

        $message = $conversation->messages()->create([
            'direction' => MessageDirection::Outbound,
            'type' => 'text',
            'body' => $body,
            'status' => MessageStatus::Pending,
            'sent_by_assistant' => $sentByAssistant,
            'sent_by_system' => $sentBySystem,
            'sent_at' => now(),
        ]);

        $conversation->update(['last_message_at' => $message->sent_at]);

        return $this->deliver($conversation, $message);
    }

    /**
     * Envia um arquivo (foto, vídeo, áudio ou documento). A legenda não vale para áudio.
     *
     * @throws ServiceWindowClosed
     */
    public function sendFile(Conversation $conversation, UploadedFile $file, ?string $caption = null): Message
    {
        $this->ensureWindowIsOpen($conversation);

        $mimeType = $this->media->baseMimeType((string) ($file->getMimeType() ?: $file->getClientMimeType()));
        $type = $this->media->sendTypeFor($mimeType);
        $caption = $caption !== null && trim($caption) !== '' && $type !== 'audio' ? trim($caption) : null;

        $message = $conversation->messages()->create([
            'direction' => MessageDirection::Outbound,
            'type' => $type,
            'body' => $caption,
            'media_path' => $this->media->storeUpload($conversation->id, $file),
            'media_mime_type' => $mimeType,
            'media_name' => $file->getClientOriginalName(),
            'status' => MessageStatus::Pending,
            'sent_at' => now(),
        ]);

        $conversation->update(['last_message_at' => $message->sent_at]);

        return $this->deliver($conversation, $message);
    }

    /**
     * Envia um template de `serviceflow.whatsapp_templates` no idioma do assistente da organização. Não depende da
     * janela de 24 h. Cada template enviado é anotado em `usage_events`, porque a Meta cobra por ele.
     *
     * @param  list<string>  $parameters  Valores de {{1}}, {{2}}... do texto, na ordem.
     *
     * @throws InvalidArgumentException Template desconhecido.
     */
    public function sendTemplate(Conversation $conversation, string $template, array $parameters = []): Message
    {
        $texts = config("serviceflow.whatsapp_templates.{$template}");

        if (! is_array($texts)) {
            throw new InvalidArgumentException("Template do WhatsApp desconhecido: {$template}.");
        }

        $locale = $this->templateLocale($conversation);
        $text = $texts[$locale] ?? $texts[Localization::defaultLocale()];

        $message = $conversation->messages()->create([
            'direction' => MessageDirection::Outbound,
            'type' => 'template',
            'body' => $this->fillParameters($text, $parameters),
            'status' => MessageStatus::Pending,
            'sent_by_system' => true,
            'sent_at' => now(),
        ]);

        $conversation->update(['last_message_at' => $message->sent_at]);

        $account = $conversation->whatsappAccount;

        try {
            $messageId = $this->client->sendTemplate(
                $account->phone_number_id,
                $account->access_token,
                $conversation->contact->wa_id,
                $template,
                config("serviceflow.whatsapp_template_languages.{$locale}", $locale),
                array_values($parameters),
            );
        } catch (WhatsAppRequestFailed $exception) {
            $message->update([
                'status' => MessageStatus::Failed,
                'error' => ['message' => $exception->getMessage(), 'details' => $exception->details],
                'status_updated_at' => now(),
            ]);

            return $message;
        }

        $message->update([
            'wa_message_id' => $messageId,
            'status' => MessageStatus::Sent,
            'status_updated_at' => now(),
        ]);

        $this->usageMeter->record($conversation->organization, UsageEventType::WhatsAppTemplate);

        return $message;
    }

    /**
     * Tenta de novo uma mensagem (texto ou arquivo) que falhou.
     *
     * @throws ServiceWindowClosed
     */
    public function retry(Message $message): Message
    {
        if ($message->direction !== MessageDirection::Outbound || $message->status !== MessageStatus::Failed) {
            return $message;
        }

        $conversation = $message->conversation;
        $this->ensureWindowIsOpen($conversation);

        $message->update(['status' => MessageStatus::Pending, 'error' => null, 'sent_at' => now()]);
        $conversation->update(['last_message_at' => $message->sent_at]);

        return $this->deliver($conversation, $message);
    }

    private function deliver(Conversation $conversation, Message $message): Message
    {
        $account = $conversation->whatsappAccount;

        try {
            $messageId = $message->media_path === null
                ? $this->client->sendText($account->phone_number_id, $account->access_token, $conversation->contact->wa_id, (string) $message->body)
                : $this->deliverFile($account->phone_number_id, $account->access_token, $conversation->contact->wa_id, $message);
        } catch (WhatsAppRequestFailed $exception) {
            $message->update([
                'status' => MessageStatus::Failed,
                'error' => ['message' => $exception->getMessage(), 'details' => $exception->details],
                'status_updated_at' => now(),
            ]);

            return $message;
        }

        $message->update([
            'wa_message_id' => $messageId,
            'status' => MessageStatus::Sent,
            'status_updated_at' => now(),
        ]);

        return $message;
    }

    /**
     * Sobe o arquivo guardado para a Meta e envia a mensagem com ele.
     *
     * @throws WhatsAppRequestFailed
     */
    private function deliverFile(string $phoneNumberId, string $accessToken, string $to, Message $message): string
    {
        $mimeType = (string) $message->media_mime_type;
        $fileName = $message->mediaFileName() ?? basename((string) $message->media_path);

        $mediaId = $this->client->uploadMedia($phoneNumberId, $accessToken, $this->media->contents((string) $message->media_path), $fileName, $mimeType);

        return $this->client->sendMedia($phoneNumberId, $accessToken, $to, $message->type, $mediaId, $message->body, $fileName);
    }

    /**
     * Idioma do assistente da organização dona da conversa; sem um idioma válido, o idioma padrão do sistema.
     */
    private function templateLocale(Conversation $conversation): string
    {
        $locale = $conversation->organization?->assistant_locale;

        return Localization::isSupportedLocale($locale) ? $locale : Localization::defaultLocale();
    }

    /**
     * @param  list<string>  $parameters
     */
    private function fillParameters(string $text, array $parameters): string
    {
        foreach (array_values($parameters) as $index => $value) {
            $text = str_replace('{{'.($index + 1).'}}', $value, $text);
        }

        return $text;
    }

    /**
     * @throws ServiceWindowClosed
     */
    private function ensureWindowIsOpen(Conversation $conversation): void
    {
        if (! $conversation->isServiceWindowOpen()) {
            throw new ServiceWindowClosed;
        }
    }
}
