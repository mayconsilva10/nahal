<?php

namespace App\Support\Live;

use App\Enums\WhatsAppAccountStatus;
use App\Models\Organization;
use App\Models\User;
use App\Models\WhatsAppAccount;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Database\Eloquent\Builder;

/**
 * Organização cujos dados reais as telas mostram.
 *
 * Com alguém logado, vale a organização desse usuário: só os dados dela aparecem. Sem login, vale a organização
 * do primeiro número do WhatsApp conectado. Os dados reais só aparecem com o modo real ligado; as conversas do
 * WhatsApp ainda dependem de um número conectado. Sem o modo real (e nos testes), as telas usam a demonstração.
 */
class CurrentOrganization
{
    private bool $resolved = false;

    private ?WhatsAppAccount $account = null;

    public function __construct(private Guard $auth) {}

    public function account(): ?WhatsAppAccount
    {
        if (! $this->resolved) {
            $this->resolved = true;
            $this->account = config('services.whatsapp.live_mode') ? $this->connectedAccount() : null;
        }

        return $this->account;
    }

    /**
     * Organização dos dados reais: a do número conectado ou, no modo real, a do usuário logado mesmo antes de
     * conectar o WhatsApp (assim o perfil e a entrevista já usam o negócio dele, e não a demonstração).
     */
    public function get(): ?Organization
    {
        $organization = $this->account()?->organization;

        if ($organization === null && config('services.whatsapp.live_mode')) {
            return $this->ofSignedInUser();
        }

        return $organization;
    }

    public function isLive(): bool
    {
        return $this->account() !== null;
    }

    /**
     * Organização do usuário logado, mesmo sem número conectado (perfil, contas conectadas).
     */
    public function ofSignedInUser(): ?Organization
    {
        $user = $this->auth->user();

        return $user instanceof User ? $user->organization : null;
    }

    private function connectedAccount(): ?WhatsAppAccount
    {
        $user = $this->auth->user();

        return WhatsAppAccount::query()
            ->with('organization')
            ->where('status', WhatsAppAccountStatus::Connected)
            ->when($user instanceof User, fn (Builder $query) => $query->where('organization_id', $user->organization_id))
            ->oldest('id')
            ->first();
    }
}
