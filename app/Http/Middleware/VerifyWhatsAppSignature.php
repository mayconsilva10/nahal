<?php

namespace App\Http\Middleware;

use App\Models\WebhookFailure;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Confere o cabeçalho X-Hub-Signature-256 (HMAC-SHA256 do corpo com o App Secret).
 */
class VerifyWhatsAppSignature
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $appSecret = (string) config('services.whatsapp.app_secret');

        if ($appSecret === '') {
            Log::error('WHATSAPP_APP_SECRET não configurado: webhook do WhatsApp recusado.');
            WebhookFailure::record(WebhookFailure::WHATSAPP, $request->getContent(), 'WHATSAPP_APP_SECRET não configurado.');

            abort(403);
        }

        $expected = 'sha256='.hash_hmac('sha256', $request->getContent(), $appSecret);

        if (! hash_equals($expected, (string) $request->header('X-Hub-Signature-256'))) {
            WebhookFailure::record(WebhookFailure::WHATSAPP, $request->getContent(), 'Assinatura inválida.');

            abort(403);
        }

        return $next($request);
    }
}
