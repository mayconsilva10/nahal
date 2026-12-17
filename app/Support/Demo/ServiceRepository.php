<?php

namespace App\Support\Demo;

use App\Support\Formatter;

/**
 * Serviços fictícios oferecidos pelo prestador (§7.4).
 *
 * Registro: id, name, description, category, price_type (fixed|from|evaluation), price (nulo em "sob avaliação"),
 * duration, region, conditions, has_photo, active.
 */
class ServiceRepository extends CatalogRepository
{
    /**
     * Tipos de preço: chave => rótulo.
     */
    public const PRICE_TYPES = [
        'fixed' => 'Preço fixo',
        'from' => 'A partir de',
        'evaluation' => 'Sob avaliação',
    ];

    /**
     * Durações sugeridas no formulário.
     */
    public const DURATIONS = ['30 minutos', '1 hora', '1 hora e 30 minutos', '2 horas', '3 horas', '4 horas', 'Meio dia', '1 dia'];

    /**
     * Ícone mostrado para cada categoria (quando não há foto).
     */
    private const CATEGORY_ICONS = [
        'Instalação' => 'wrench',
        'Limpeza' => 'sparkles',
        'Manutenção' => 'cog',
        'Conserto' => 'wrench',
    ];

    /**
     * Preço como aparece para o prestador e nos orçamentos: "R$ 200,00", "A partir de R$ 450,00" ou "Sob avaliação".
     *
     * @param  array<string, mixed>  $service
     */
    public static function priceLabel(array $service): string
    {
        return match ($service['price_type']) {
            'fixed' => Formatter::money((float) $service['price']),
            'from' => __('A partir de :price', ['price' => Formatter::money((float) $service['price'])]),
            default => __('Sob avaliação'),
        };
    }

    /**
     * @param  array<string, mixed>  $service
     */
    public static function icon(array $service): string
    {
        return self::CATEGORY_ICONS[$service['category'] ?? ''] ?? 'briefcase';
    }

    /**
     * Categorias já usadas (sugestões para o formulário).
     *
     * @return list<string>
     */
    public function categories(): array
    {
        return $this->all()->pluck('category')->filter()->unique()->sort()->values()->all();
    }

    protected function searchableFields(): array
    {
        return ['name', 'code', 'description', 'category'];
    }

    protected function collection(): string
    {
        return 'services';
    }

    protected function seed(): array
    {
        $service = fn (int $id, string $name, string $category, string $priceType, ?float $price, ?string $duration, string $description, ?string $conditions = null, bool $active = true): array => [
            'id' => $id,
            'name' => $name,
            'description' => $description,
            'category' => $category,
            'price_type' => $priceType,
            'price' => $price,
            'duration' => $duration,
            'region' => 'Campinas e região',
            'conditions' => $conditions,
            'has_photo' => false,
            'active' => $active,
        ];

        return [
            $service(1, 'Instalação de ar-condicionado', 'Instalação', 'from', 450.0, '2 horas', 'Instalação de aparelhos split, com suporte, tubulação e teste de funcionamento.', 'Inclui até 3 metros de tubulação. Acima disso, o metro é cobrado à parte.'),
            $service(2, 'Limpeza de ar-condicionado', 'Limpeza', 'evaluation', null, '1 hora', 'Limpeza de filtros, serpentina e bandeja do aparelho split.', 'O valor depende da quantidade e do tamanho dos aparelhos.'),
            $service(3, 'Manutenção preventiva', 'Manutenção', 'from', 150.0, '1 hora e 30 minutos', 'Revisão completa para evitar defeitos: limpeza, medição de gás e parte elétrica.'),
            $service(4, 'Higienização completa', 'Limpeza', 'fixed', 220.0, '2 horas', 'Desmontagem e lavagem com produto bactericida. Indicada para quem tem alergia.'),
            $service(5, 'Recarga de gás', 'Manutenção', 'from', 250.0, '1 hora', 'Recarga de gás refrigerante com teste de vazamento.', 'Valor final depende do tipo de gás e da potência do aparelho.'),
            $service(6, 'Desinstalação de ar-condicionado', 'Instalação', 'fixed', 200.0, '1 hora', 'Retirada do aparelho com recolhimento do gás, pronta para mudança.'),
            $service(7, 'Troca de capacitor', 'Conserto', 'fixed', 180.0, '1 hora', 'Substituição do capacitor quando o aparelho liga mas não gela. Peça inclusa.'),
            $service(8, 'Visita técnica para diagnóstico', 'Conserto', 'fixed', 80.0, '1 hora', 'Visita para descobrir o defeito e passar o orçamento do conserto.', 'O valor da visita é descontado se o conserto for fechado.'),
            $service(9, 'Conserto de vazamento', 'Conserto', 'evaluation', null, null, 'Localização e reparo de vazamento de gás ou de água.', 'Preciso ver o aparelho antes de passar o valor.'),
            $service(10, 'Limpeza de dreno', 'Limpeza', 'fixed', 120.0, '30 minutos', 'Desentupimento da mangueira de dreno quando o aparelho está pingando.'),
            $service(11, 'Instalação de ar de janela', 'Instalação', 'fixed', 250.0, '1 hora e 30 minutos', 'Instalação de aparelho de janela em vão já pronto.', null, false),
            $service(12, 'Contrato de manutenção para empresas', 'Manutenção', 'evaluation', null, null, 'Visitas mensais para lojas e escritórios, com relatório.', 'Valor conforme a quantidade de aparelhos.', false),
        ];
    }
}
