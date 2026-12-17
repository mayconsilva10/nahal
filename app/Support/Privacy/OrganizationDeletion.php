<?php

namespace App\Support\Privacy;

use App\Models\Organization;
use App\Support\Admin\Audit;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Cashier\Subscription;

/**
 * "Apagar minha conta" (direitos do titular, LGPD/RGPD): cancela o plano no Stripe na hora e depois apaga a organização
 * com tudo o que é dela (usuários, clientes, conversas, arquivos, orçamentos, OS, agenda, dinheiro, cobranças do plano).
 * As faturas continuam guardadas no Stripe pelo prazo legal. Diferente da pausa por falta de pagamento, que nunca apaga.
 */
class OrganizationDeletion
{
    /**
     * Apaga a organização. Se o Stripe recusar o cancelamento, a exceção sobe e nada é apagado.
     */
    public function delete(Organization $organization): void
    {
        $cancelledSubscriptions = $this->cancelSubscriptions($organization);

        $userIds = $organization->users()->pluck('id');
        $usersCount = $userIds->count();
        $mediaDirectories = [
            ...$organization->conversations()->pluck('conversations.id')->map(fn (int $id): string => 'whatsapp-media/'.$id),
            ...$organization->serviceOrders()->pluck('id')->map(fn (int $id): string => 'service-orders/'.$id),
        ];

        DB::transaction(function () use ($organization, $userIds, $usersCount, $cancelledSubscriptions): void {
            DB::table('sessions')->whereIn('user_id', $userIds)->delete();

            $subscriptionIds = $organization->subscriptions()->pluck('id');
            DB::table('subscription_items')->whereIn('subscription_id', $subscriptionIds)->delete();
            $organization->subscriptions()->delete();

            // Gravado antes de apagar: o usuário some (user_id nulo), então o nome do negócio e o e-mail de quem pediu
            // ficam nos dados, como prova do pedido para o admin.
            Audit::record('privacy.account_deleted', $organization, [
                'organization_id' => $organization->getKey(),
                'organization_name' => $organization->name,
                'requested_by' => Auth::user()?->email,
                'country' => $organization->country,
                'stripe_id' => $organization->stripe_id,
                'users_deleted' => $usersCount,
                'subscriptions_cancelled' => $cancelledSubscriptions,
            ]);

            $organization->delete();
        });

        foreach ($mediaDirectories as $directory) {
            Storage::disk('local')->deleteDirectory($directory);
        }
    }

    /**
     * Encerra na hora todo plano que ainda não acabou (sem esperar o fim do mês pago).
     *
     * @return int Quantos planos foram cancelados no Stripe.
     */
    public function cancelSubscriptions(Organization $organization): int
    {
        $cancelled = 0;

        $organization->subscriptions()->get()
            ->reject(fn (Subscription $subscription): bool => $subscription->ended())
            ->each(function (Subscription $subscription) use (&$cancelled): void {
                $subscription->cancelNow();
                $cancelled++;
            });

        return $cancelled;
    }
}
