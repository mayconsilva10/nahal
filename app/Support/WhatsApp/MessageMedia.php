<?php

namespace App\Support\WhatsApp;

use App\Models\Message;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Arquivos das mensagens com mídia, guardados no disco do app.
 *
 * Os enviados pelo prestador são gravados no envio. Os recebidos do cliente são baixados da Meta
 * na primeira vez que alguém abre e ficam guardados, porque a Meta só mantém a mídia por um tempo.
 */
class MessageMedia
{
    private const DIRECTORY = 'whatsapp-media';

    /**
     * Maior arquivo aceito pelo WhatsApp (documentos).
     */
    public const MAX_BYTES = 100 * 1024 * 1024;

    /**
     * Formatos que o WhatsApp entrega como foto, vídeo ou áudio; os demais vão como documento.
     *
     * @var array<string, list<string>>
     */
    private const SEND_TYPES = [
        'image' => ['image/jpeg', 'image/png'],
        'video' => ['video/mp4', 'video/3gpp'],
        'audio' => ['audio/aac', 'audio/amr', 'audio/mpeg', 'audio/mp4', 'audio/ogg'],
    ];

    /**
     * Limite do WhatsApp por tipo de envio.
     *
     * @var array<string, int>
     */
    private const SEND_LIMITS = [
        'image' => 5 * 1024 * 1024,
        'video' => 16 * 1024 * 1024,
        'audio' => 16 * 1024 * 1024,
        'document' => self::MAX_BYTES,
    ];

    /**
     * Formatos que o navegador pode mostrar dentro da página; os demais são sempre baixados.
     */
    private const INLINE_MIME_TYPES = [
        'image/jpeg', 'image/png', 'image/webp', 'image/gif',
        'video/mp4', 'video/3gpp',
        'audio/aac', 'audio/amr', 'audio/mpeg', 'audio/mp4', 'audio/ogg',
        'application/pdf',
    ];

    public function __construct(private CloudApiClient $client) {}

    /**
     * Tipo de mensagem do WhatsApp usado para enviar um arquivo com este formato.
     */
    public function sendTypeFor(string $mimeType): string
    {
        $mimeType = $this->baseMimeType($mimeType);

        foreach (self::SEND_TYPES as $type => $mimeTypes) {
            if (in_array($mimeType, $mimeTypes, true)) {
                return $type;
            }
        }

        return 'document';
    }

    public function sendLimitFor(string $type): int
    {
        return self::SEND_LIMITS[$type] ?? self::MAX_BYTES;
    }

    /**
     * Grava o arquivo escolhido pelo prestador e devolve o caminho no disco.
     */
    public function storeUpload(int $conversationId, UploadedFile $file): string
    {
        $extension = $file->getClientOriginalExtension() ?: ($file->guessExtension() ?? 'bin');

        return $this->disk()->putFileAs(
            self::DIRECTORY.'/'.$conversationId,
            $file,
            Str::uuid()->toString().'.'.strtolower($extension),
        );
    }

    /**
     * Garante o arquivo da mensagem no disco, baixando da Meta se ainda não estiver guardado.
     *
     * @return array{path: string, mime_type: string}|null
     */
    public function ensureStored(Message $message): ?array
    {
        if ($message->media_path !== null && $this->disk()->exists($message->media_path)) {
            return ['path' => $message->media_path, 'mime_type' => (string) $message->media_mime_type];
        }

        $mediaId = $message->whatsappMediaId();

        if ($mediaId === null) {
            return null;
        }

        $file = $this->client->downloadMedia($mediaId, (string) $message->conversation->whatsappAccount->access_token, self::MAX_BYTES);
        $mimeType = $this->baseMimeType($file['mime_type'] !== '' ? $file['mime_type'] : (string) data_get($message->payload, "{$message->type}.mime_type"));
        $path = self::DIRECTORY.'/'.$message->conversation_id.'/'.Str::uuid()->toString().'.'.$this->extensionFor($mimeType);

        $this->disk()->put($path, $file['content']);
        $message->update(['media_path' => $path, 'media_mime_type' => $mimeType]);

        return ['path' => $path, 'mime_type' => $mimeType];
    }

    public function contents(string $path): string
    {
        return (string) $this->disk()->get($path);
    }

    public function absolutePath(string $path): string
    {
        return $this->disk()->path($path);
    }

    public function canShowInline(string $mimeType): bool
    {
        return in_array($this->baseMimeType($mimeType), self::INLINE_MIME_TYPES, true);
    }

    /**
     * "audio/ogg; codecs=opus" vira "audio/ogg".
     */
    public function baseMimeType(string $mimeType): string
    {
        return strtolower(trim(Str::before($mimeType, ';')));
    }

    private function extensionFor(string $mimeType): string
    {
        return match ($mimeType) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'video/mp4' => 'mp4',
            'video/3gpp' => '3gp',
            'audio/ogg' => 'ogg',
            'audio/mpeg' => 'mp3',
            'audio/mp4' => 'm4a',
            'audio/aac' => 'aac',
            'audio/amr' => 'amr',
            'application/pdf' => 'pdf',
            default => 'bin',
        };
    }

    private function disk(): Filesystem
    {
        return Storage::disk('local');
    }
}
