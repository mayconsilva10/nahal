<?php

namespace App\Http\Controllers;

use App\Enums\PlanPauseReason;
use App\Enums\PlanStatus;
use App\Models\Organization;
use App\Models\WebhookFailure;
use App\Support\Billing\StripeInvoiceRecorder;
use Illuminate\Http\Request;
use Laravel\Cashier\Http\Controllers\WebhookController;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Webhooks do Stripe (assinatura já conferida pelo middleware VerifyStripeSignature). O Cashier mantém a tabela de
 * assinaturas; aqui entram o histórico de cobranças, o plano ativo ou pausado, o ciclo mensal e a gravação das falhas.
 * O pagamento só é confirmado por aqui, nunca pela volta do navegador.
 */
class StripeWebhookController extends WebhookController
{
    /**
     * Não chama o construtor do Cashier: a assinatura é sempre conferida na rota, mesmo sem segredo configurado.
     */
    public function __construct(private StripeInvoiceRecorder $invoices) {}

    /**
     * Qualquer erro ao tratar o aviso fica gravado e devolve erro ao Stripe, que tenta de novo mais tarde.
     */
    public function handleWebhook(Request $request): Response
    {
        try {
            return parent::handleWebhook($request);
        } catch (Throwable $exception) {
            WebhookFailure::record(WebhookFailure::STRIPE, $request->getContent(), $exception->getMessage());

            throw $exception;
        }
    }

    /**
     * Pagamento aprovado: entra no histórico, o plano fica ativo e o ciclo começa (ou renova).
     *
     * @param  array<string, mixed>  $payload
     */
    protected function handleInvoicePaymentSucceeded(array $payload): Response
    {
        $organization = $this->organizationFor($payload);

        if ($organization !== null) {
            $this->invoices->paid($organization, $payload['data']['object']);
        }

        return parent::handleInvoicePaymentSucceeded($payload);
    }

    /**
     * Pagamento recusado: entra no histórico e o assistente pausa.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function handleInvoicePaymentFailed(array $payload): Response
    {
        $organization = $this->organizationFor($payload);

        if ($organization !== null) {
            $this->invoices->failed($organization, $payload['data']['object']);
        }

        return $this->successMethod();
    }

    /**
     * Assinatura encerrada no Stripe (cancelada ou sem pagamento depois das novas tentativas): o assistente pausa.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function handleCustomerSubscriptionDeleted(array $payload): Response
    {
        $organization = $this->organizationFor($payload);

        if ($organization !== null && $organization->plan_status !== PlanStatus::Trial) {
            $organization->pausePlan(PlanPauseReason::SubscriptionEnded);
        }

        return parent::handleCustomerSubscriptionDeleted($payload);
    }

    /**
     * Organização dona do cliente do Stripe. Cliente desconhecido fica gravado como falha (sem pedir que o Stripe repita).
     *
     * @param  array<string, mixed>  $payload
     */
    private function organizationFor(array $payload): ?Organization
    {
        $organization = $this->getUserByStripeId($payload['data']['object']['customer'] ?? null);

        if (! $organization instanceof Organization) {
            WebhookFailure::record(WebhookFailure::STRIPE, (string) json_encode($payload), 'Cliente do Stripe sem organização.');

            return null;
        }

        return $organization;
    }
}
