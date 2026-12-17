<?php

namespace App\Http\Middleware;

use App\Models\WebhookFailure;
use Closure;
use Illuminate\Http\Request;
use Stripe\Exception\SignatureVerificationException;
use Stripe\WebhookSignature;
use Symfony\Component\HttpFoundation\Response;

/**
 * Confere o cabeçalho Stripe-Signature com o STRIPE_WEBHOOK_SECRET. Sem segredo configurado ou com assinatura
 * inválida, o aviso é recusado e a falha fica gravada.
 */
class VerifyStripeSignature
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $secret = (string) config('cashier.webhook.secret');

        if ($secret === '') {
            WebhookFailure::record(WebhookFailure::STRIPE, $request->getContent(), 'STRIPE_WEBHOOK_SECRET não configurado.');

            abort(403);
        }

        try {
            WebhookSignature::verifyHeader(
                $request->getContent(),
                (string) $request->header('Stripe-Signature'),
                $secret,
                (int) config('cashier.webhook.tolerance'),
            );
        } catch (SignatureVerificationException $exception) {
            WebhookFailure::record(WebhookFailure::STRIPE, $request->getContent(), 'Assinatura inválida: '.$exception->getMessage());

            abort(403);
        }

        return $next($request);
    }
}
