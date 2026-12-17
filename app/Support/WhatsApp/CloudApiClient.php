<?php

namespace App\Support\WhatsApp;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Chamadas à WhatsApp Cloud API (Graph API da Meta). O token é sempre o da organização dona do número.
 */
class CloudApiClient
{
    private const BASE_URL = 'https://graph.facebook.com';

    private const TIMEOUT_SECONDS = 20;

    private const UPLOAD_TIMEOUT_SECONDS = 120;

    public function __construct(private string $graphApiVersion) {}

    /**
     * Envia uma mensagem de texto livre e devolve o wamid gerado pela Meta.
     */
    public function sendText(string $phoneNumberId, string $accessToken, string $to, string $body): string
    {
        $response = $this->request($accessToken, 'post', "/{$phoneNumberId}/messages", [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $to,
            'type' => 'text',
            'text' => ['preview_url' => false, 'body' => $body],
        ]);

        $messageId = $response->json('messages.0.id');

        if (! is_string($messageId) || $messageId === '') {
            throw new WhatsAppRequestFailed('A Cloud API não devolveu o identificador da mensagem.');
        }

        return $messageId;
    }

    /**
     * Envia um template aprovado (vale mesmo com a janela de 24 h fechada) e devolve o wamid gerado pela Meta.
     *
     * @param  list<string>  $bodyParameters  Valores de {{1}}, {{2}}... do corpo, na ordem.
     */
    public function sendTemplate(string $phoneNumberId, string $accessToken, string $to, string $name, string $languageCode, array $bodyParameters = []): string
    {
        $template = ['name' => $name, 'language' => ['code' => $languageCode]];

        if ($bodyParameters !== []) {
            $template['components'] = [[
                'type' => 'body',
                'parameters' => array_map(fn (string $value): array => ['type' => 'text', 'text' => $value], $bodyParameters),
            ]];
        }

        $response = $this->request($accessToken, 'post', "/{$phoneNumberId}/messages", [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $to,
            'type' => 'template',
            'template' => $template,
        ]);

        $messageId = $response->json('messages.0.id');

        if (! is_string($messageId) || $messageId === '') {
            throw new WhatsAppRequestFailed('A Cloud API não devolveu o identificador da mensagem.');
        }

        return $messageId;
    }

    /**
     * Sobe um arquivo para a Meta e devolve o identificador da mídia, usado em seguida no envio.
     */
    public function uploadMedia(string $phoneNumberId, string $accessToken, string $contents, string $fileName, string $mimeType): string
    {
        try {
            $response = $this->client($accessToken)
                ->timeout(self::UPLOAD_TIMEOUT_SECONDS)
                ->attach('file', $contents, $fileName, ['Content-Type' => $mimeType])
                ->post("/{$phoneNumberId}/media", [
                    'messaging_product' => 'whatsapp',
                    'type' => $mimeType,
                ]);
        } catch (ConnectionException $exception) {
            throw new WhatsAppRequestFailed('Não foi possível enviar o arquivo para o WhatsApp.', previous: $exception);
        }

        $this->ensureSucceeded($response);
        $mediaId = $response->json('id');

        if (! is_string($mediaId) || $mediaId === '') {
            throw new WhatsAppRequestFailed('A Cloud API não devolveu o identificador do arquivo.');
        }

        return $mediaId;
    }

    /**
     * Envia uma mídia já enviada à Meta (image, video, audio ou document) e devolve o wamid.
     * Áudio não aceita legenda; documento leva o nome do arquivo.
     */
    public function sendMedia(string $phoneNumberId, string $accessToken, string $to, string $type, string $mediaId, ?string $caption = null, ?string $fileName = null): string
    {
        $media = array_filter([
            'id' => $mediaId,
            'caption' => $type !== 'audio' && $caption !== null && $caption !== '' ? $caption : null,
            'filename' => $type === 'document' ? $fileName : null,
        ], fn (?string $value): bool => $value !== null);

        $response = $this->request($accessToken, 'post', "/{$phoneNumberId}/messages", [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $to,
            'type' => $type,
            $type => $media,
        ]);

        $messageId = $response->json('messages.0.id');

        if (! is_string($messageId) || $messageId === '') {
            throw new WhatsAppRequestFailed('A Cloud API não devolveu o identificador da mensagem.');
        }

        return $messageId;
    }

    /**
     * Baixa uma mídia recebida (áudio, foto, documento). A Meta devolve primeiro uma URL temporária,
     * que só pode ser baixada com o mesmo token e expira em poucos minutos.
     *
     * Mídias maiores que $maxBytes não são baixadas (MediaTooLarge).
     *
     * @return array{content: string, mime_type: string}
     *
     * @throws WhatsAppRequestFailed
     */
    public function downloadMedia(string $mediaId, string $accessToken, int $maxBytes): array
    {
        $media = $this->request($accessToken, 'get', "/{$mediaId}");
        $url = $media->json('url');

        if (! is_string($url) || $url === '') {
            throw new WhatsAppRequestFailed('A Cloud API não devolveu o endereço da mídia.');
        }

        if ((int) $media->json('file_size', 0) > $maxBytes) {
            throw new MediaTooLarge('A mídia passa do tamanho aceito.');
        }

        try {
            $file = Http::withToken($accessToken)->timeout(self::UPLOAD_TIMEOUT_SECONDS)->get($url);
        } catch (ConnectionException $exception) {
            throw new WhatsAppRequestFailed('Não foi possível baixar a mídia do WhatsApp.', previous: $exception);
        }

        if ($file->failed()) {
            throw new WhatsAppRequestFailed(sprintf('O download da mídia respondeu %d.', $file->status()));
        }

        if (strlen($file->body()) > $maxBytes) {
            throw new MediaTooLarge('A mídia passa do tamanho aceito.');
        }

        return [
            'content' => $file->body(),
            'mime_type' => (string) ($media->json('mime_type') ?? $file->header('Content-Type')),
        ];
    }

    /**
     * Dados do número (também confirma que o token tem acesso a ele).
     *
     * @return array{display_phone_number: ?string, verified_name: ?string}
     */
    public function phoneNumber(string $phoneNumberId, string $accessToken): array
    {
        $response = $this->request($accessToken, 'get', "/{$phoneNumberId}", [
            'fields' => 'display_phone_number,verified_name',
        ]);

        return [
            'display_phone_number' => $response->json('display_phone_number'),
            'verified_name' => $response->json('verified_name'),
        ];
    }

    /**
     * Inscreve o aplicativo da plataforma para receber os eventos da conta do WhatsApp Business.
     */
    public function subscribeApp(string $businessAccountId, string $accessToken): void
    {
        $this->request($accessToken, 'post', "/{$businessAccountId}/subscribed_apps");
    }

    /**
     * Cancela a inscrição do aplicativo nos eventos da conta (usado ao desconectar o número).
     */
    public function unsubscribeApp(string $businessAccountId, string $accessToken): void
    {
        $this->request($accessToken, 'delete', "/{$businessAccountId}/subscribed_apps");
    }

    /**
     * Registra o número na Cloud API (necessário para enviar mensagens). O PIN vira a verificação em duas etapas.
     */
    public function registerPhoneNumber(string $phoneNumberId, string $accessToken, string $pin): void
    {
        $this->request($accessToken, 'post', "/{$phoneNumberId}/register", [
            'messaging_product' => 'whatsapp',
            'pin' => $pin,
        ]);
    }

    /**
     * Pede à Meta para trazer os dados do aplicativo WhatsApp Business (coexistência): "smb_app_state_sync"
     * para os contatos e "history" para as conversas antigas. Cada tipo só pode ser pedido uma vez, até 24 horas
     * depois da conexão; o conteúdo chega depois pelos webhooks.
     */
    public function syncBusinessAppData(string $phoneNumberId, string $accessToken, string $syncType): void
    {
        $this->request($accessToken, 'post', "/{$phoneNumberId}/smb_app_data", [
            'messaging_product' => 'whatsapp',
            'sync_type' => $syncType,
        ]);
    }

    /**
     * Troca o código devolvido pelo Embedded Signup pelo token de acesso da empresa do cliente.
     * O código vale só por alguns segundos.
     */
    public function exchangeCodeForToken(string $appId, string $appSecret, string $code): string
    {
        try {
            $response = Http::baseUrl(self::BASE_URL.'/'.$this->graphApiVersion)
                ->acceptJson()
                ->timeout(self::TIMEOUT_SECONDS)
                ->get('/oauth/access_token', [
                    'client_id' => $appId,
                    'client_secret' => $appSecret,
                    'code' => $code,
                ]);
        } catch (ConnectionException $exception) {
            throw new WhatsAppRequestFailed('Não foi possível conectar à Meta para concluir a conexão.', previous: $exception);
        }

        $this->ensureSucceeded($response);
        $accessToken = $response->json('access_token');

        if (! is_string($accessToken) || $accessToken === '') {
            throw new WhatsAppRequestFailed('A Meta não devolveu o token de acesso.');
        }

        return $accessToken;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function request(string $accessToken, string $method, string $path, array $data = []): Response
    {
        try {
            $response = $this->client($accessToken)->{$method}($path, $data);
        } catch (ConnectionException $exception) {
            throw new WhatsAppRequestFailed('Não foi possível conectar à Cloud API do WhatsApp.', previous: $exception);
        }

        $this->ensureSucceeded($response);

        return $response;
    }

    /**
     * @throws WhatsAppRequestFailed
     */
    private function ensureSucceeded(Response $response): void
    {
        if ($response->failed()) {
            $error = $response->json('error');
            $error = is_array($error) ? $error : [];

            throw new WhatsAppRequestFailed(
                sprintf('Cloud API respondeu %d: %s', $response->status(), $error['message'] ?? 'erro desconhecido'),
                $error,
            );
        }
    }

    private function client(string $accessToken): PendingRequest
    {
        return Http::baseUrl(self::BASE_URL.'/'.$this->graphApiVersion)
            ->withToken($accessToken)
            ->acceptJson()
            ->timeout(self::TIMEOUT_SECONDS);
    }
}
