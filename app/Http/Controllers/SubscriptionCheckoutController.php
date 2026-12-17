<?php

namespace App\Http\Controllers;

use App\Models\Organization;
use App\Support\Billing\CouponCode;
use App\Support\Billing\SubscriptionCheckout;
use App\Support\Live\CurrentOrganization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Botões "Assinar" e "Pagar e reativar": levam o cliente à página de pagamento do Stripe. Com cobrança em aberto, vai
 * direto à fatura pendente (nunca cria uma segunda assinatura). Sem Price configurado ou já assinando, volta ao Início.
 * O cupom guardado na sessão (link ou "Tem um cupom?") vai junto, se ainda valer.
 */
class SubscriptionCheckoutController extends Controller
{
    public function __invoke(CurrentOrganization $currentOrganization, SubscriptionCheckout $checkout, CouponCode $couponCode): RedirectResponse
    {
        $organization = $currentOrganization->ofSignedInUser();

        abort_if($organization === null, 404);

        if ($checkout->hasUnpaidSubscription($organization)) {
            return $this->redirectToUnpaidInvoice($organization, $checkout);
        }

        if (! $checkout->canStart($organization)) {
            return to_route('inicio', ['assinatura' => $organization->subscribed(SubscriptionCheckout::SUBSCRIPTION) ? 'ativa' : 'indisponivel']);
        }

        try {
            $url = $checkout->start($organization, app()->getLocale(), $couponCode->current());
        } catch (Throwable $exception) {
            Log::error('Não foi possível abrir o pagamento do plano no Stripe.', ['organization_id' => $organization->id, 'error' => $exception->getMessage()]);

            return to_route('inicio', ['assinatura' => 'indisponivel']);
        }

        return redirect()->away($url, 303);
    }

    private function redirectToUnpaidInvoice(Organization $organization, SubscriptionCheckout $checkout): RedirectResponse
    {
        try {
            $url = $checkout->unpaidInvoiceUrl($organization);
        } catch (Throwable $exception) {
            Log::error('Não foi possível abrir a fatura em aberto do plano no Stripe.', ['organization_id' => $organization->id, 'error' => $exception->getMessage()]);

            $url = null;
        }

        return $url === null ? to_route('inicio', ['assinatura' => 'indisponivel']) : redirect()->away($url, 303);
    }
}
