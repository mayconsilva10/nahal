<?php

namespace App\Support\WhatsApp;

use App\Enums\WhatsAppAccountStatus;
use App\Models\Organization;
use App\Models\User;
use App\Models\WhatsAppAccount;
use App\Support\Demo\BusinessRepository;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Database\Eloquent\Builder;

/**
 * Liga, confere e desliga o número do WhatsApp (Cloud API) de uma organização.
 *
 * Usado pela tela de conexão (Embedded Signup ou dados da API) e pelo comando whatsapp:connect.
 */
class AccountConnector
{
    public function __construct(private CloudApiClient $client, private Guard $auth) {}

    /**
     * Número que as telas consideram ligado: o primeiro conectado ou, se nenhum, o primeiro com erro.
     * Com usuário logado, só olha os números da organização dele.
     */
    public function currentAccount(): ?WhatsAppAccount
    {
        $organizationId = $this->signedInOrganizationId();

        return WhatsAppAccount::query()
            ->when($organizationId !== null, fn (Builder $query) => $query->where('organization_id', $organizationId))
            ->whereIn('status', [WhatsAppAccountStatus::Connected, WhatsAppAccountStatus::Error])
            ->orderByRaw('case when status = ? then 0 else 1 end', [WhatsAppAccountStatus::Connected->value])
            ->oldest('id')
            ->first();
    }

    /**
     * Organização que recebe uma nova conexão: a do usuário logado; sem login (comando), a do último número já
     * ligado ou uma nova, criada com o perfil do cadastro.
     */
    public function organizationForNewConnection(BusinessRepository $business): Organization
    {
        $user = $this->auth->user();

        if ($user instanceof User && $user->organization !== null) {
            return $user->organization;
        }

        $previous = WhatsAppAccount::query()->latest('id')->first();

        if ($previous !== null) {
            return $previous->organization;
        }

        $profile = $business->profile();

        return Organization::query()->firstOrCreate(['name' => $profile['business_name']], [
            'owner_name' => $profile['owner_name'],
            'activity' => $profile['activity'],
            'city' => $profile['city'],
            'region' => $profile['region'],
            'phone' => $profile['phone'],
            'email' => $profile['email'],
        ]);
    }

    /**
     * Conclui o Embedded Signup: troca o código pelo token, registra o número e o liga à organização.
     *
     * Quando o prestador conecta o número que já usa no aplicativo WhatsApp Business (coexistência), o número já
     * está registrado na Meta: em vez de registrar, pede a sincronização dos contatos e do histórico do aplicativo.
     *
     * @return array{account: WhatsAppAccount, warnings: list<string>}
     *
     * @throws WhatsAppRequestFailed
     */
    public function connectFromEmbeddedSignup(Organization $organization, string $code, string $phoneNumberId, string $businessAccountId, bool $fromBusinessApp = false): array
    {
        $accessToken = $this->client->exchangeCodeForToken(
            (string) config('services.whatsapp.app_id'),
            (string) config('services.whatsapp.app_secret'),
            $code,
        );

        $result = $this->connect($organization, $phoneNumberId, $businessAccountId, $accessToken, registerPhoneNumber: ! $fromBusinessApp);

        if ($fromBusinessApp) {
            foreach (['smb_app_state_sync', 'history'] as $syncType) {
                try {
                    $this->client->syncBusinessAppData($phoneNumberId, $accessToken, $syncType);
                } catch (WhatsAppRequestFailed $exception) {
                    report($exception);
                }
            }
        }

        return $result;
    }

    /**
     * Valida o token na Meta, inscreve o aplicativo nos eventos da conta e grava o número como conectado.
     * Falhas na inscrição ou no registro não impedem a conexão: voltam como avisos.
     *
     * @return array{account: WhatsAppAccount, warnings: list<string>}
     *
     * @throws WhatsAppRequestFailed quando o token não dá acesso ao número.
     */
    public function connect(Organization $organization, string $phoneNumberId, string $businessAccountId, string $accessToken, bool $registerPhoneNumber = false): array
    {
        $phone = $this->client->phoneNumber($phoneNumberId, $accessToken);
        $warnings = [];

        if ($registerPhoneNumber) {
            try {
                $this->client->registerPhoneNumber($phoneNumberId, $accessToken, (string) random_int(100000, 999999));
            } catch (WhatsAppRequestFailed $exception) {
                $warnings[] = __('O número não foi registrado na Cloud API (:error). Se o envio de mensagens falhar, confira o número no Gerenciador do WhatsApp.', ['error' => $exception->getMessage()]);
            }
        }

        try {
            $this->client->subscribeApp($businessAccountId, $accessToken);
        } catch (WhatsAppRequestFailed $exception) {
            $warnings[] = __('Não foi possível assinar os eventos da conta (:error). Sem isso, as mensagens recebidas não chegam.', ['error' => $exception->getMessage()]);
        }

        $account = WhatsAppAccount::query()->updateOrCreate(['phone_number_id' => $phoneNumberId], [
            'organization_id' => $organization->id,
            'business_account_id' => $businessAccountId,
            'display_phone_number' => $phone['display_phone_number'],
            'verified_name' => $phone['verified_name'],
            'access_token' => $accessToken,
            'status' => WhatsAppAccountStatus::Connected,
            'connected_at' => now(),
            'last_checked_at' => now(),
        ]);

        return ['account' => $account, 'warnings' => $warnings];
    }

    /**
     * Confere na Meta se o token ainda dá acesso ao número e atualiza a situação.
     */
    public function check(WhatsAppAccount $account): bool
    {
        try {
            $phone = $this->client->phoneNumber($account->phone_number_id, $account->access_token);
        } catch (WhatsAppRequestFailed) {
            $account->update(['status' => WhatsAppAccountStatus::Error, 'last_checked_at' => now()]);

            return false;
        }

        $account->update([
            'display_phone_number' => $phone['display_phone_number'] ?? $account->display_phone_number,
            'verified_name' => $phone['verified_name'] ?? $account->verified_name,
            'status' => WhatsAppAccountStatus::Connected,
            'last_checked_at' => now(),
        ]);

        return true;
    }

    /**
     * Desliga o número: para de receber eventos e as telas voltam à demonstração. As conversas ficam guardadas.
     */
    public function disconnect(WhatsAppAccount $account): void
    {
        try {
            $this->client->unsubscribeApp($account->business_account_id, $account->access_token);
        } catch (WhatsAppRequestFailed) {
            // O número é desligado mesmo assim; a inscrição pode ser removida depois no painel da Meta.
        }

        $account->update(['status' => WhatsAppAccountStatus::Disconnected]);
    }

    private function signedInOrganizationId(): ?int
    {
        $user = $this->auth->user();

        return $user instanceof User ? $user->organization_id : null;
    }
}
