<?php

namespace App\Console\Commands;

use App\Models\Organization;
use App\Support\WhatsApp\AccountConnector;
use App\Support\WhatsApp\WhatsAppRequestFailed;
use Illuminate\Console\Command;

/**
 * Cadastra (ou atualiza) um número da Cloud API numa organização — usado com o número de teste da Meta
 * sem passar pela tela de conexão. Segue o mesmo caminho de uma conta comum.
 */
class WhatsAppConnectAccount extends Command
{
    /**
     * @var string
     */
    protected $signature = 'whatsapp:connect
        {--organization= : Nome da organização (criada se não existir)}
        {--phone-number-id= : Phone Number ID mostrado em WhatsApp > Configuração da API}
        {--business-account-id= : ID da conta do WhatsApp Business (WABA)}';

    /**
     * @var string
     */
    protected $description = 'Conecta um número do WhatsApp (Cloud API) a uma organização';

    public function handle(AccountConnector $connector): int
    {
        $organizationName = $this->option('organization') ?: $this->ask('Nome da organização', (string) config('app.name'));
        $phoneNumberId = $this->option('phone-number-id') ?: $this->ask('Phone Number ID');
        $businessAccountId = $this->option('business-account-id') ?: $this->ask('WhatsApp Business Account ID (WABA)');
        $accessToken = (string) $this->secret('Token de acesso (não aparece na tela)');

        if (blank($phoneNumberId) || blank($businessAccountId) || $accessToken === '') {
            $this->error('Phone Number ID, WABA ID e token são obrigatórios.');

            return self::FAILURE;
        }

        $organization = Organization::query()->firstOrCreate(['name' => $organizationName]);

        try {
            ['account' => $account, 'warnings' => $warnings] = $connector->connect($organization, $phoneNumberId, $businessAccountId, $accessToken);
        } catch (WhatsAppRequestFailed $exception) {
            $this->error('Não foi possível validar o número: '.$exception->getMessage());

            return self::FAILURE;
        }

        foreach ($warnings as $warning) {
            $this->warn($warning);
        }

        $this->info(sprintf(
            'Número %s (%s) conectado à organização "%s".',
            $account->display_phone_number ?? $phoneNumberId,
            $account->verified_name ?? 'sem nome verificado',
            $organization->name,
        ));

        return self::SUCCESS;
    }
}
