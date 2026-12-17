<?php

namespace App\Support\Demo;

/**
 * Produtos fictícios vendidos pelo prestador (§7.4). Custo e estoque são opcionais: quem só quer cadastrar preços não precisa controlar estoque.
 *
 * Registro: id, name, description, price, cost (opcional), stock (opcional), availability, active.
 */
class ProductRepository extends CatalogRepository
{
    public const AVAILABILITIES = ['Pronta entrega', 'Sob encomenda', 'Em falta'];

    protected function searchableFields(): array
    {
        return ['name', 'code', 'description'];
    }

    protected function collection(): string
    {
        return 'products';
    }

    protected function seed(): array
    {
        return [
            ['id' => 1, 'name' => 'Suporte metálico', 'description' => 'Suporte de parede para condensadora de até 18.000 BTUs.', 'price' => 80.0, 'cost' => 45.0, 'stock' => 6, 'availability' => 'Pronta entrega', 'active' => true],
            ['id' => 2, 'name' => 'Kit de tubulação (3 metros)', 'description' => 'Tubos de cobre isolados, cabo e mangueira de dreno.', 'price' => 180.0, 'cost' => 110.0, 'stock' => 4, 'availability' => 'Pronta entrega', 'active' => true],
            ['id' => 3, 'name' => 'Controle remoto universal', 'description' => 'Compatível com as principais marcas de split.', 'price' => 60.0, 'cost' => null, 'stock' => null, 'availability' => 'Sob encomenda', 'active' => true],
            ['id' => 4, 'name' => 'Canaleta de acabamento (2 metros)', 'description' => 'Esconde a tubulação na parede. Cor branca.', 'price' => 40.0, 'cost' => 18.0, 'stock' => 0, 'availability' => 'Em falta', 'active' => true],
            ['id' => 5, 'name' => 'Capa protetora para condensadora', 'description' => 'Protege a unidade externa de sol e chuva.', 'price' => 45.0, 'cost' => null, 'stock' => null, 'availability' => 'Sob encomenda', 'active' => false],
        ];
    }
}
