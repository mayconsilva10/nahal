<?php

namespace Database\Seeders;

use App\Models\Organization;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Conta de demonstração oferecida na tela de entrada (somente no ambiente local).
     */
    public const DEMO_EMAIL = 'maycon@climatizacao.com.br';

    public const DEMO_PASSWORD = 'demonstracao';

    /**
     * Cria o negócio de demonstração e o usuário que entra nele.
     */
    public function run(): void
    {
        $organization = Organization::query()->firstOrCreate(
            ['email' => self::DEMO_EMAIL],
            [
                'name' => 'Maycon Climatização',
                'owner_name' => 'Maycon Oliveira',
                'activity' => 'Técnico de ar-condicionado',
                'city' => 'Campinas - SP',
                'region' => 'Campinas, Sumaré, Hortolândia e Valinhos',
                'phone' => '(19) 99876-5432',
            ],
        );

        if ($organization->users()->where('email', self::DEMO_EMAIL)->doesntExist()) {
            $user = $organization->users()->make([
                'name' => 'Maycon Oliveira',
                'email' => self::DEMO_EMAIL,
                'password' => self::DEMO_PASSWORD,
            ]);
            $user->email_verified_at = now();
            $user->save();
        }
    }
}
