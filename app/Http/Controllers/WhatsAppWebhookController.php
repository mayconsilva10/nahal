<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessWhatsAppWebhook;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Webhook único da plataforma para todos os números conectados (Cloud API da Meta).
 */
class WhatsAppWebhookController extends Controller
{
    /**
     * Verificação inicial feita pela Meta ao cadastrar a URL do webhook.
     */
    public function verify(Request $request): Response
    {
        $verifyToken = (string) config('services.whatsapp.verify_token');

        abort_unless(
            $request->query('hub_mode') === 'subscribe'
                && $verifyToken !== ''
                && hash_equals($verifyToken, (string) $request->query('hub_verify_token')),
            403,
        );

        return response((string) $request->query('hub_challenge'), 200, ['Content-Type' => 'text/plain']);
    }

    /**
     * Recebe o evento (já com assinatura validada) e processa em fila, respondendo rápido à Meta.
     */
    public function receive(Request $request): JsonResponse
    {
        $payload = $request->json()->all();

        if ($payload !== []) {
            ProcessWhatsAppWebhook::dispatch($payload);
        }

        return response()->json(['received' => true]);
    }
}
