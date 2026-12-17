<?php

namespace App\Support\Ai;

use App\Models\Message;
use App\Support\WhatsApp\CloudApiClient;
use App\Support\WhatsApp\MediaTooLarge;
use App\Support\WhatsApp\WhatsAppRequestFailed;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Lê as mídias recebidas no WhatsApp para o assistente: transcreve áudios e resume PDFs.
 * O texto fica em `messages.media_text`; o arquivo em si não é guardado.
 *
 * Fotos e vídeos nunca são lidos (consumiriam muitos tokens): o assistente pede ao cliente texto, PDF ou áudio.
 * Figurinhas, formatos não aceitos ou arquivos grandes demais ficam sem leitura (a conversa vai para atendimento humano).
 */
class MediaReader
{
    /**
     * Tipos de mensagem que o assistente tenta ler.
     */
    public const READABLE_TYPES = ['audio', 'voice', 'document'];

    /**
     * Limite de tamanho por tipo: o arquivo vai inteiro (em base64) na requisição à IA.
     *
     * @var array<string, int>
     */
    private const MAX_BYTES = [
        'audio' => 10 * 1024 * 1024,
        'document' => 5 * 1024 * 1024,
    ];

    /**
     * A IA cobra cada página do PDF: documentos mais longos não são lidos.
     */
    public const MAX_DOCUMENT_PAGES = 20;

    private const TEXT_LIMIT = 2000;

    /**
     * Formatos aceitos pela IA, por tipo de mensagem.
     *
     * @var array<string, list<string>>
     */
    private const SUPPORTED_MIME_TYPES = [
        'audio' => ['audio/ogg', 'audio/mpeg', 'audio/mp3', 'audio/aac', 'audio/wav', 'audio/flac', 'audio/mp4'],
        'document' => ['application/pdf'],
    ];

    /**
     * Mensagens cuja mídia passou do tamanho ou do número de páginas aceito.
     *
     * @var array<int, true>
     */
    private array $tooLarge = [];

    public function __construct(
        private AiProvider $ai,
        private CloudApiClient $client,
        private AiContext $context,
    ) {}

    /**
     * A mídia da mensagem não foi lida por ser grande ou longa demais (o assistente pede ao cliente algo menor).
     */
    public function wasTooLarge(Message $message): bool
    {
        return isset($this->tooLarge[$message->id]);
    }

    /**
     * Lê a mídia da mensagem e grava o texto. Devolve null quando não deu para ler.
     */
    public function read(Message $message): ?string
    {
        return $this->context->for($message->conversation->organization, fn (): ?string => $this->readForOrganization($message));
    }

    private function readForOrganization(Message $message): ?string
    {
        $kind = $message->type === 'voice' ? 'audio' : $message->type;
        $media = $message->payload[$message->type] ?? null;
        $mediaId = is_array($media) ? ($media['id'] ?? null) : null;

        if (! isset(self::SUPPORTED_MIME_TYPES[$kind]) || ! is_string($mediaId) || $mediaId === '') {
            return null;
        }

        if (! $this->isSupported($kind, (string) ($media['mime_type'] ?? ''))) {
            return null;
        }

        try {
            $file = $this->client->downloadMedia(
                $mediaId,
                (string) $message->conversation->whatsappAccount->access_token,
                self::MAX_BYTES[$kind],
            );

            $mimeType = $this->baseMimeType($file['mime_type'] !== '' ? $file['mime_type'] : (string) $media['mime_type']);

            if ($mimeType === '' || ! $this->isSupported($kind, $mimeType)) {
                return null;
            }

            if ($kind === 'document' && $this->pageCount($file['content']) > self::MAX_DOCUMENT_PAGES) {
                $this->tooLarge[$message->id] = true;

                return null;
            }

            $text = $kind === 'audio'
                ? $this->ai->transcribe($file['content'], $mimeType)
                : $this->ai->describe($file['content'], $mimeType, $this->documentInstruction());
        } catch (MediaTooLarge) {
            $this->tooLarge[$message->id] = true;

            return null;
        } catch (WhatsAppRequestFailed|AiRequestFailed $exception) {
            Log::warning('Não foi possível ler a mídia recebida.', ['message_id' => $message->id, 'error' => $exception->getMessage()]);

            return null;
        }

        $text = Str::limit(trim($text), self::TEXT_LIMIT);

        if ($text === '') {
            return null;
        }

        $message->update(['media_text' => $text]);

        return $text;
    }

    /**
     * Páginas do PDF, contadas pelos objetos /Type /Page. PDFs com objetos compactados podem dar 0
     * (contagem desconhecida): esses ficam só com o limite de tamanho.
     */
    private function pageCount(string $content): int
    {
        return (int) preg_match_all('#/Type\s*/Page(?![a-zA-Z])#', $content);
    }

    private function isSupported(string $kind, string $mimeType): bool
    {
        return $mimeType === '' || in_array($this->baseMimeType($mimeType), self::SUPPORTED_MIME_TYPES[$kind], true);
    }

    /**
     * "audio/ogg; codecs=opus" vira "audio/ogg".
     */
    private function baseMimeType(string $mimeType): string
    {
        return strtolower(trim(Str::before($mimeType, ';')));
    }

    private function documentInstruction(): string
    {
        return 'Um cliente enviou este documento a um pequeno prestador de serviços pelo WhatsApp. '
            .'Resuma em até 4 frases, o que ele contém, destacando o que ajuda a atender: '
            .'serviços ou produtos citados, valores, datas, endereços e nomes. Devolva só o resumo, sem markdown.';
    }
}
