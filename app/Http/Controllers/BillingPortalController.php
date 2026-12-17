<?php

namespace App\Http\Controllers;

use App\Models\Organization;
use App\Support\Billing\BillingPortal;
use App\Support\Live\CurrentOrganization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Botões "Trocar cartão" e "Cancelar o plano" da tela Meu plano: levam o cliente à página do Stripe já no passo certo.
 * Sem assinatura ou com o Stripe fora do ar, volta para Meu plano com um aviso.
 */
class BillingPortalController extends Controller
{
    public function changeCard(CurrentOrganization $currentOrganization, BillingPortal $portal): RedirectResponse
    {
        return $this->redirectTo($currentOrganization, $portal, fn (Organization $organization, string $locale): string => $portal->changeCardUrl($organization, $locale));
    }

    public function cancel(CurrentOrganization $currentOrganization, BillingPortal $portal): RedirectResponse
    {
        return $this->redirectTo($currentOrganization, $portal, fn (Organization $organization, string $locale): string => $portal->cancelUrl($organization, $locale));
    }

    /**
     * @param  callable(Organization, string): string  $url
     */
    private function redirectTo(CurrentOrganization $currentOrganization, BillingPortal $portal, callable $url): RedirectResponse
    {
        $organization = $currentOrganization->ofSignedInUser();

        abort_if($organization === null, 404);

        if (! $portal->canOpen($organization)) {
            return to_route('meu-plano', ['aviso' => 'indisponivel']);
        }

        try {
            return redirect()->away($url($organization, app()->getLocale()), 303);
        } catch (Throwable $exception) {
            Log::error('Não foi possível abrir a página do Stripe para cuidar do plano.', ['organization_id' => $organization->id, 'error' => $exception->getMessage()]);

            return to_route('meu-plano', ['aviso' => 'indisponivel']);
        }
    }
}
