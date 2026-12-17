<?php

namespace App\Support\Demo;

/**
 * Perfil do negócio e do usuário (dados fictícios).
 */
class BusinessRepository
{
    private const STORE_KEY = 'business';

    /**
     * Atividades mais comuns oferecidas no cadastro do negócio.
     */
    public const ACTIVITIES = [
        'Técnico de ar-condicionado',
        'Eletricista',
        'Encanador',
        'Pintor',
        'Pedreiro',
        'Marceneiro',
        'Montador de móveis',
        'Técnico de informática',
        'Jardineiro',
        'Diarista',
        'Chaveiro',
    ];

    /**
     * Dados complementares do perfil (razão social, CNPJ, redes sociais e endereço) ainda não preenchidos.
     */
    public const EMPTY_DETAILS = [
        'legal_name' => '',
        'document' => '',
        'instagram' => '',
        'facebook' => '',
        'website' => '',
        'zip_code' => '',
        'street' => '',
        'address_number' => '',
        'address_complement' => '',
        'neighborhood' => '',
        'share_address' => false,
    ];

    public function __construct(protected DemoStore $store) {}

    /**
     * @return array{owner_name: string, owner_first_name: string, business_name: string, activity: string, city: string, region: string, phone: string, email: string, services_summary: string, legal_name: string, document: string, instagram: string, facebook: string, website: string, zip_code: string, street: string, address_number: string, address_complement: string, neighborhood: string, share_address: bool, knowledge_progress: int}
     */
    public function profile(): array
    {
        return array_merge($this->defaults(), $this->stored());
    }

    /**
     * Atualiza o perfil.
     *
     * @param  array<string, mixed>  $changes
     */
    public function update(array $changes): void
    {
        $this->store->putValue(self::STORE_KEY, array_merge($this->store->value(self::STORE_KEY), $changes));
    }

    /**
     * Valores usados quando o perfil ainda não tem a informação.
     *
     * @return array{owner_name: string, owner_first_name: string, business_name: string, activity: string, city: string, region: string, phone: string, email: string, services_summary: string, legal_name: string, document: string, instagram: string, facebook: string, website: string, zip_code: string, street: string, address_number: string, address_complement: string, neighborhood: string, share_address: bool, knowledge_progress: int}
     */
    protected function defaults(): array
    {
        return [
            'owner_name' => 'Maycon Oliveira',
            'owner_first_name' => 'Maycon',
            'business_name' => 'Maycon Climatização',
            'activity' => 'Técnico de ar-condicionado',
            'city' => 'Campinas - SP',
            'region' => 'Campinas, Sumaré, Hortolândia e Valinhos',
            'phone' => '(19) 99876-5432',
            'email' => 'maycon@climatizacao.com.br',
            'services_summary' => 'Instalação, limpeza e manutenção preventiva de ar-condicionado split.',
            ...self::EMPTY_DETAILS,
            'knowledge_progress' => 78,
        ];
    }

    /**
     * Informações já gravadas do perfil.
     *
     * @return array<string, mixed>
     */
    protected function stored(): array
    {
        return $this->store->value(self::STORE_KEY);
    }
}
