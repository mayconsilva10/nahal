<?php

namespace Tests\Feature;

use App\Support\Demo\ProductRepository;
use App\Support\Demo\ServiceRepository;
use Livewire\Livewire;
use Tests\TestCase;

class CatalogTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->signIn();
    }

    public function test_services_tab_lists_services_with_counts_and_prices(): void
    {
        $this->get(route('servicos.index'))
            ->assertOk()
            ->assertSee('<title>Produtos e Serviços · ServiceFlow</title>', false)
            ->assertSeeInOrder(['Serviços', '12', 'Produtos', '5'])
            ->assertSee('Instalação de ar-condicionado')
            ->assertSee('A partir de R$ 450,00')
            ->assertSee('Sob avaliação')
            ->assertSee('A partir de R$ 150,00')
            ->assertSee('Buscar serviço...')
            ->assertSee('Adicionar serviço')
            ->assertSee(route('servicos.edit', 1), false)
            ->assertSee(route('servicos.importar'), false)
            ->assertSee('Navegação principal');
    }

    public function test_products_tab_lists_products_with_optional_cost_and_stock(): void
    {
        Livewire::withQueryParams(['aba' => 'produtos'])
            ->test('pages::catalog.index')
            ->assertSee('Suporte metálico')
            ->assertSee('R$ 80,00')
            ->assertSee('Controle remoto universal')
            ->assertSee('Sob encomenda')
            ->assertSee('Em falta')
            ->assertSee('Adicionar produto')
            ->assertSee(route('servicos.produtos.create'), false)
            ->assertDontSee('Instalação de ar-condicionado');
    }

    public function test_search_and_status_filter_narrow_the_list(): void
    {
        $component = Livewire::test('pages::catalog.index')
            ->set('search', 'limpeza')
            ->assertSee('Limpeza de ar-condicionado')
            ->assertSee('Limpeza de dreno')
            ->assertDontSee('Recarga de gás');

        $component->call('clearSearch')
            ->call('setStatus', 'inativos')
            ->assertSee('Instalação de ar de janela')
            ->assertSee('Contrato de manutenção para empresas')
            ->assertDontSee('Recarga de gás');

        $component->set('search', 'xyz')
            ->assertSee('Nenhum serviço encontrado')
            ->assertSee('Limpar busca e filtro');

        $component->call('setStatus', 'qualquer')->assertSet('status', 'todos');
    }

    public function test_status_counts_are_shown_per_tab(): void
    {
        Livewire::test('pages::catalog.index')
            ->assertSeeInOrder(['Todos', '12', 'Ativos', '10', 'Inativos', '2'])
            ->call('setTab', 'produtos')
            ->assertSeeInOrder(['Todos', '5', 'Ativos', '4', 'Inativos', '1']);
    }

    public function test_toggle_active_updates_the_list_and_can_be_undone(): void
    {
        $component = Livewire::test('pages::catalog.index')
            ->call('toggleActive', 4)
            ->assertSee('Serviço “Higienização completa” desativado.')
            ->assertSet('undoId', 4)
            ->assertSeeInOrder(['Ativos', '9', 'Inativos', '3']);

        $this->assertFalse(app(ServiceRepository::class)->find(4)['active']);

        $component->call('toggleActive', 4, true)
            ->assertSee('Pronto, desfeito.')
            ->assertSet('undoId', null);

        $this->assertTrue(app(ServiceRepository::class)->find(4)['active']);
    }

    public function test_empty_catalog_is_simulated(): void
    {
        $this->get(route('servicos.index', ['simular' => 'vazio']))
            ->assertOk()
            ->assertSee('Nenhum serviço cadastrado')
            ->assertSee('Enviar lista');
    }

    public function test_service_form_requires_name_and_price_unless_under_evaluation(): void
    {
        Livewire::test('pages::catalog.service-form')
            ->set('priceType', 'from')
            ->call('save')
            ->assertHasErrors(['name' => 'required', 'price' => 'required']);

        Livewire::test('pages::catalog.service-form')
            ->set('name', 'Troca de placa')
            ->set('price', 'abc')
            ->call('save')
            ->assertHasErrors('price')
            ->assertSee('Digite só o valor, por exemplo 450,00.');

        Livewire::test('pages::catalog.service-form')
            ->set('name', 'Instalação de ar-condicionado')
            ->set('priceType', 'evaluation')
            ->call('save')
            ->assertHasErrors('name')
            ->assertSee('Você já tem o serviço');
    }

    public function test_new_service_is_saved_and_appears_in_the_list(): void
    {
        Livewire::test('pages::catalog.service-form')
            ->set('name', 'Instalação de cortina de ar')
            ->set('category', 'Instalação')
            ->set('priceType', 'from')
            ->set('price', '1.250,50')
            ->set('duration', '3 horas')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('servicos.index'));

        $service = app(ServiceRepository::class)->findByName('instalação de cortina de ar');

        $this->assertSame(1250.5, $service['price']);
        $this->assertTrue($service['active']);

        $this->get(route('servicos.index'))
            ->assertSee('Instalação de cortina de ar')
            ->assertSee('A partir de R$ 1.250,50')
            ->assertSeeInOrder(['Serviços', '13']);
    }

    public function test_editing_a_service_keeps_changes_and_can_deactivate_it(): void
    {
        $this->get(route('servicos.edit', 1))
            ->assertOk()
            ->assertSee('Editar serviço')
            ->assertSee('Instalação de ar-condicionado');

        Livewire::test('pages::catalog.service-form', ['service' => 1])
            ->assertSet('price', '450,00')
            ->assertSet('priceType', 'from')
            ->set('priceType', 'evaluation')
            ->assertSet('price', '')
            ->set('active', false)
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('servicos.index'));

        $service = app(ServiceRepository::class)->find(1);
        $this->assertSame('evaluation', $service['price_type']);
        $this->assertNull($service['price']);
        $this->assertFalse($service['active']);

        $this->get(route('servicos.edit', 999))->assertNotFound();
    }

    public function test_service_form_can_be_prefilled_by_query_string(): void
    {
        Livewire::withQueryParams(['nome' => 'Limpeza de janela', 'tipo_preco' => 'fixed', 'preco' => '120,00', 'duracao' => '45 minutos'])
            ->test('pages::catalog.service-form')
            ->assertSet('name', 'Limpeza de janela')
            ->assertSet('price', '120,00')
            ->assertSet('duration', '45 minutos')
            ->assertSee('45 minutos');
    }

    public function test_product_form_validates_and_saves_with_optional_fields(): void
    {
        Livewire::test('pages::catalog.product-form')
            ->call('save')
            ->assertHasErrors(['name' => 'required', 'price' => 'required']);

        Livewire::test('pages::catalog.product-form')
            ->set('name', 'Mangueira de dreno')
            ->set('price', '25,00')
            ->set('cost', '10,00')
            ->assertSee('Você ganha R$ 15,00 por unidade.')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('servicos.index', ['aba' => 'produtos']));

        $product = app(ProductRepository::class)->findByName('Mangueira de dreno');
        $this->assertSame(25.0, $product['price']);
        $this->assertSame(10.0, $product['cost']);
        $this->assertNull($product['stock']);

        Livewire::test('pages::catalog.product-form', ['product' => 1])
            ->assertSet('stock', '6')
            ->set('stock', '-2')
            ->call('save')
            ->assertHasErrors('stock');
    }

    public function test_editing_a_product_updates_the_products_tab(): void
    {
        Livewire::test('pages::catalog.product-form', ['product' => 1])
            ->set('price', '95,00')
            ->set('stock', '')
            ->call('save')
            ->assertHasNoErrors();

        $product = app(ProductRepository::class)->find(1);
        $this->assertSame(95.0, $product['price']);
        $this->assertNull($product['stock']);

        $this->get(route('servicos.index', ['aba' => 'produtos']))
            ->assertSee('Alterações salvas.')
            ->assertSee('R$ 95,00');
    }
}
