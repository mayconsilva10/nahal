<?php

namespace App\Http\Controllers;

use App\Models\Message;
use App\Support\Live\CurrentOrganization;
use App\Support\WhatsApp\MessageMedia;
use App\Support\WhatsApp\WhatsAppRequestFailed;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Abre (ou baixa, com ?baixar=1) o arquivo de uma mensagem da tela Mensagens: foto, vídeo, áudio ou documento.
 * Só entrega mensagens da organização atual. Formatos que o navegador poderia executar são sempre baixados.
 */
class MessageMediaController extends Controller
{
    public function __invoke(Request $request, Message $message, CurrentOrganization $organization, MessageMedia $media): BinaryFileResponse
    {
        $organizationId = $organization->get()?->id;

        abort_if($organizationId === null || $message->conversation->organization_id !== $organizationId || ! $message->hasMedia(), 404);

        try {
            $file = $media->ensureStored($message);
        } catch (WhatsAppRequestFailed $exception) {
            Log::warning('Não foi possível baixar a mídia da mensagem.', ['message_id' => $message->id, 'error' => $exception->getMessage()]);

            abort(404, 'O WhatsApp não tem mais este arquivo.');
        }

        abort_if($file === null, 404);

        $fileName = $message->mediaFileName() ?? basename($file['path']);
        $headers = ['Content-Type' => $file['mime_type'] ?: 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff'];
        $absolutePath = $media->absolutePath($file['path']);

        if ($request->boolean('baixar') || ! $media->canShowInline($file['mime_type'])) {
            return response()->download($absolutePath, $fileName, $headers);
        }

        return response()->file($absolutePath, $headers + ['Cache-Control' => 'private, max-age=86400']);
    }
}
