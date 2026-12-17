<?php

namespace Tests\Feature;

use App\Support\Ai\CatalogListReader;
use App\Support\Demo\ProductRepository;
use App\Support\Demo\ServiceRepository;
use App\Support\XlsxText;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;
use ZipArchive;

class CatalogImportTest extends TestCase
{
    private const GEMINI_URL = 'generativelanguage.googleapis.com/*';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->signIn();
    }

    public function test_page_is_reachable_from_the_catalog(): void
    {
        $this->get(route('servicos.index'))
            ->assertOk()
            ->assertSee(route('servicos.importar'), false);

        $this->get(route('servicos.importar'))
            ->assertOk()
            ->assertSee('<title>Cadastrar por lista · ServiceFlow</title>', false)
            ->assertSee('Toque para escolher o arquivo')
            ->assertSee('Nada é salvo sem você confirmar.');
    }

    public function test_without_ai_a_csv_is_read_line_by_line(): void
    {
        $items = app(CatalogListReader::class)->read("Nome;Preço\nFiltro de ar lavável;R$ 35,00\nSuporte metálico;80.50\nControle universal;\n", 'product');

        $this->assertCount(3, $items);
        $this->assertSame(['product', 'Filtro de ar lavável', 35.0], [$items[0]['type'], $items[0]['name'], $items[0]['price']]);
        $this->assertSame(80.5, $items[1]['price']);
        $this->assertSame('Controle universal', $items[2]['name']);
        $this->assertNull($items[2]['price']);
    }

    public function test_without_ai_a_type_column_separates_products_from_services(): void
    {
        $items = app(CatalogListReader::class)->read("Tipo;Nome;Preço\nProduto;Filtro de ar lavável;35\nServiço;Limpeza de dreno;120\nPeça;Capacitor 35uF;28\n;Visita técnica;80\n", 'service');

        $this->assertSame(
            [['product', 'Filtro de ar lavável', 35.0], ['service', 'Limpeza de dreno', 120.0], ['product', 'Capacitor 35uF', 28.0], ['service', 'Visita técnica', 80.0]],
            array_map(fn (array $item): array => [$item['type'], $item['name'], $item['price']], $items),
        );
    }

    public function test_the_provider_can_change_the_type_of_an_item_before_saving(): void
    {
        $component = Livewire::test('pages::catalog.import')
            ->call('useTyping')
            ->set('listText', "Nome;Preço\nFiltro de ar lavável;35\nTroca de serpentina;\n")
            ->call('read')
            ->assertSee('É um serviço')
            ->assertSee('Mudar para produto');

        $component->call('changeType', 0)
            ->assertSee('É um produto')
            ->assertSee('Mudar para serviço');

        $this->assertSame(['product', 'fixed', 'new', true], [
            $component->get('items')[0]['type'], $component->get('items')[0]['price_type'],
            $component->get('items')[0]['status'], $component->get('items')[0]['selected'],
        ]);

        $component->call('changeType', 1)
            ->assertSee('Sem preço de venda.');
        $this->assertSame(['blocked', false], [$component->get('items')[1]['status'], $component->get('items')[1]['selected']]);

        $component->call('changeType', 1);
        $this->assertSame(['service', 'evaluation', 'new', true], [
            $component->get('items')[1]['type'], $component->get('items')[1]['price_type'],
            $component->get('items')[1]['status'], $component->get('items')[1]['selected'],
        ]);

        $component->call('save');

        $this->assertSame(35.0, app(ProductRepository::class)->findByName('Filtro de ar lavável')['price']);
        $this->assertNull(app(ServiceRepository::class)->findByName('Filtro de ar lavável'));
        $this->assertSame('evaluation', app(ServiceRepository::class)->findByName('Troca de serpentina')['price_type']);
    }

    public function test_without_ai_a_text_list_never_invents_a_price(): void
    {
        $items = app(CatalogListReader::class)->read("Limpeza de dreno - R$ 120\nConserto de vazamento\nLimpeza de dreno - 130", 'service');

        $this->assertCount(2, $items);
        $this->assertSame(['Limpeza de dreno', 'fixed', 120.0], [$items[0]['name'], $items[0]['price_type'], $items[0]['price']]);
        $this->assertSame(['Conserto de vazamento', 'evaluation', null], [$items[1]['name'], $items[1]['price_type'], $items[1]['price']]);
    }

    public function test_files_saved_by_excel_are_converted_to_utf8(): void
    {
        $this->assertSame("Instalação;10\n", CatalogListReader::fileText(mb_convert_encoding("Instalação;10\r\n", 'Windows-1252', 'UTF-8')));
    }

    public function test_ai_reads_a_mixed_list_and_the_provider_saves_the_selected_items(): void
    {
        config(['services.gemini.key' => 'test-key']);
        Http::fake([self::GEMINI_URL => Http::response($this->geminiBody(['items' => [
            ['type' => 'service', 'name' => 'Higienização de split', 'price' => 180, 'price_type' => 'from', 'duration' => '1 hora', 'description' => '', 'category' => 'Limpeza', 'stock' => -1],
            ['type' => 'product', 'name' => 'Filtro de ar lavável', 'price' => 35, 'price_type' => 'fixed', 'stock' => 10],
            ['type' => 'product', 'name' => 'Controle universal', 'price' => 0, 'price_type' => 'fixed', 'stock' => -1],
            ['type' => 'service', 'name' => 'Instalação de ar-condicionado', 'price' => 450, 'price_type' => 'from'],
            ['type' => 'service', 'name' => 'Pintura de grade', 'price' => 0, 'price_type' => 'evaluation'],
        ]]))]);

        $component = Livewire::test('pages::catalog.import')
            ->set('listFile', UploadedFile::fake()->createWithContent('lista.csv', "Higienização split a partir de 180\nFiltro lavável 35 (10 un)\nControle universal\nInstalação 450\nPintura de grade"))
            ->call('read')
            ->assertHasNoErrors()
            ->assertSet('phase', 'review')
            ->assertSee('Encontrei 5 itens')
            ->assertSee('A partir de R$ 180,00 · 1 hora')
            ->assertSee('R$ 35,00 · 10 no estoque')
            ->assertSee('Sem preço de venda.')
            ->assertSee('Já está cadastrado igual à lista.')
            ->assertSee('3 novos, 1 sem mudança, 1 com problema')
            ->assertSee('Salvar 3 itens');

        Http::assertSent(fn (Request $request): bool => str_contains((string) json_encode($request->data(), JSON_UNESCAPED_UNICODE), 'Filtro lavável 35 (10 un)'));

        $component->call('toggle', 4)
            ->assertSee('Salvar 2 itens')
            ->call('save')
            ->assertRedirect(route('servicos.index'));

        $this->assertSame('Pronto! Da sua lista, cadastrei 2 itens novos.', session('catalog_notice'));

        $service = app(ServiceRepository::class)->findByName('Higienização de split');
        $this->assertSame(['from', 180.0, '1 hora', 'Limpeza'], [$service['price_type'], $service['price'], $service['duration'], $service['category']]);
        $this->assertSame(10, app(ProductRepository::class)->findByName('Filtro de ar lavável')['stock']);
        $this->assertNull(app(ProductRepository::class)->findByName('Controle universal'));
        $this->assertNull(app(ServiceRepository::class)->findByName('Pintura de grade'));
    }

    public function test_items_already_registered_are_updated_only_with_what_the_list_brought(): void
    {
        $component = Livewire::test('pages::catalog.import', [])
            ->call('useTyping')
            ->set('listText', "Código;Produto;Preço;Estoque\nSM-01;SUPORTE METALICO;95,00;12\nKT-3;Kit de tubulação (3 metros);180;4\nCN-9;Bomba de dreno;210;")
            ->set('type', 'product')
            ->call('read')
            ->assertSee('1 novo, 2 para atualizar')
            ->assertSee('Cadastro atual: “Suporte metálico”')
            ->assertSee('R$ 80,00')
            ->assertSee('R$ 95,00')
            ->assertSee('Salvar 3 itens');

        $this->assertSame(['update', 'update', 'new'], array_column($component->get('items'), 'status'));
        $this->assertSame(['Código', 'Preço', 'Estoque'], array_column($component->get('items')[0]['changes'], 'label'));
        $this->assertSame(['Código'], array_column($component->get('items')[1]['changes'], 'label'));

        $component->call('save')->assertRedirect(route('servicos.index', ['aba' => 'produtos']));

        $this->assertSame('Pronto! Da sua lista, cadastrei 1 item novo e atualizei 2 itens.', session('catalog_notice'));

        $products = app(ProductRepository::class);
        $support = $products->find(1);
        $this->assertSame(['Suporte metálico', 'SM-01', 95.0, 12, 45.0], [$support['name'], $support['code'], $support['price'], $support['stock'], $support['cost']]);
        $this->assertSame('Suporte de parede para condensadora de até 18.000 BTUs.', $support['description']);
        $this->assertSame('CN-9', $products->findByName('Bomba de dreno')['code']);
    }

    public function test_the_code_finds_the_item_even_when_the_name_changed(): void
    {
        $products = app(ProductRepository::class);
        $products->save(['id' => 1, 'code' => 'SM-01']);

        $component = Livewire::test('pages::catalog.import')
            ->set('type', 'product')
            ->call('useTyping')
            ->set('listText', "Código;Nome;Preço\nsm-01;Suporte de parede reforçado;80\nKT-3;Suporte metálico;99")
            ->call('read');

        $items = $component->get('items');
        $this->assertSame('update', $items[0]['status']);
        $this->assertSame([['label' => 'Nome', 'from' => 'Suporte metálico', 'to' => 'Suporte de parede reforçado']], $items[0]['changes']);
        $this->assertSame('blocked', $items[1]['status']);
        $this->assertStringContainsString('com outro código (SM-01)', $items[1]['problem']);

        $component->call('save');

        $this->assertSame('Suporte de parede reforçado', $products->find(1)['name']);
        $this->assertSame(80.0, $products->find(1)['price']);
    }

    public function test_a_service_without_price_in_the_list_keeps_its_current_price(): void
    {
        $component = Livewire::test('pages::catalog.import')
            ->call('useTyping')
            ->set('listText', "instalacao de AR-CONDICIONADO\nRecarga de gás - R$ 300")
            ->call('read');

        $items = $component->get('items');
        $this->assertSame('same', $items[0]['status']);
        $this->assertSame('update', $items[1]['status']);
        $this->assertSame([['label' => 'Preço', 'from' => 'A partir de R$ 250,00', 'to' => 'R$ 300,00']], $items[1]['changes']);

        $component->call('save');

        $service = app(ServiceRepository::class)->findByName('Recarga de gás');
        $this->assertSame(['fixed', 300.0, '1 hora'], [$service['price_type'], $service['price'], $service['duration']]);
        $this->assertSame(450.0, app(ServiceRepository::class)->find(1)['price']);
    }

    public function test_the_ai_receives_the_code_field(): void
    {
        config(['services.gemini.key' => 'test-key']);
        Http::fake([self::GEMINI_URL => Http::response($this->geminiBody(['items' => [
            ['type' => 'product', 'code' => 'SM-01', 'name' => 'Suporte metálico', 'price' => 80, 'price_type' => 'fixed', 'stock' => -1],
        ]]))]);

        $items = app(CatalogListReader::class)->read('SM-01 Suporte metálico 80');

        $this->assertSame('SM-01', $items[0]['code']);
        Http::assertSent(fn (Request $request): bool => isset($request->data()['generationConfig']['responseSchema']['properties']['items']['items']['properties']['code']));
    }

    public function test_forms_save_the_code_and_refuse_a_repeated_one(): void
    {
        Livewire::test('pages::catalog.product-form', ['product' => 1])
            ->set('code', 'SM-01')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('SM-01', app(ProductRepository::class)->find(1)['code']);

        Livewire::test('pages::catalog.product-form', ['product' => 2])
            ->set('code', ' sm-01 ')
            ->call('save')
            ->assertHasErrors('code')
            ->assertSee('Esse código já está no produto “Suporte metálico”.');

        Livewire::test('pages::catalog.service-form', ['service' => 1])
            ->assertSee('Código')
            ->set('code', 'INST-1')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('INST-1', app(ServiceRepository::class)->find(1)['code']);
    }

    public function test_when_the_ai_fails_the_list_is_still_read(): void
    {
        config(['services.gemini.key' => 'test-key']);
        Http::fake([self::GEMINI_URL => Http::response([], 500)]);

        Livewire::test('pages::catalog.import')
            ->call('useTyping')
            ->set('listText', 'Suporte de parede para split - R$ 80')
            ->call('read')
            ->assertSet('phase', 'review')
            ->assertSee('Suporte de parede para split');
    }

    public function test_an_excel_spreadsheet_is_read_as_rows_of_cells(): void
    {
        $text = XlsxText::read($this->spreadsheet());

        $this->assertSame("Produto\tPreço\tEstoque\nFiltro de ar lavável\t35.5\t10\nSuporte metálico\t\t3\nControle universal\t80", $text);
    }

    public function test_an_excel_file_is_imported_without_ai(): void
    {
        Livewire::test('pages::catalog.import')
            ->set('listFile', UploadedFile::fake()->createWithContent('lista.xlsx', (string) file_get_contents($this->spreadsheet())))
            ->call('read')
            ->assertHasNoErrors()
            ->assertSet('phase', 'review')
            ->assertSee('Encontrei 3 itens')
            ->assertSee('Filtro de ar lavável')
            ->assertSee('R$ 35,50')
            ->assertSee('Controle universal');
    }

    public function test_a_broken_excel_file_shows_a_friendly_message(): void
    {
        Livewire::test('pages::catalog.import')
            ->set('listFile', UploadedFile::fake()->createWithContent('lista.xlsx', 'isto não é uma planilha'))
            ->call('read')
            ->assertHasErrors('listFile')
            ->assertSee('Não consegui abrir essa planilha.')
            ->assertSet('phase', 'send');
    }

    public function test_only_spreadsheets_and_text_files_are_accepted(): void
    {
        Livewire::test('pages::catalog.import')
            ->set('listFile', UploadedFile::fake()->create('lista.pdf', 10, 'application/pdf'))
            ->call('read')
            ->assertHasErrors(['listFile' => 'extensions'])
            ->assertSet('phase', 'send');
    }

    public function test_a_list_without_items_shows_a_friendly_message(): void
    {
        Livewire::test('pages::catalog.import')
            ->call('useTyping')
            ->set('listText', "Nome;Preço\n\n")
            ->call('read')
            ->assertHasErrors('listText')
            ->assertSee('Não encontrei nenhum produto ou serviço nessa lista.')
            ->assertSet('phase', 'send');
    }

    /**
     * Planilha .xlsx mínima, como o Excel grava: textos compartilhados (um com formatação mista),
     * texto direto na célula, números, célula vazia no meio da linha e linha vazia.
     */
    private function spreadsheet(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'lista').'.xlsx';
        $main = 'xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0"?><workbook '.$main.' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Itens" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="worksheet" Target="worksheets/itens.xml"/></Relationships>');
        $zip->addFromString('xl/sharedStrings.xml', '<?xml version="1.0"?><sst '.$main.'><si><t>Produto</t></si><si><t>Preço</t></si><si><r><t>Filtro de ar </t></r><r><rPr><b/></rPr><t>lavável</t></r></si><si><t>Estoque</t></si></sst>');
        $zip->addFromString('xl/worksheets/itens.xml', '<?xml version="1.0"?><worksheet '.$main.'><sheetData>'
            .'<row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1" t="s"><v>1</v></c><c r="C1" t="s"><v>3</v></c></row>'
            .'<row r="2"><c r="A2" t="s"><v>2</v></c><c r="B2"><v>35.499999999999</v></c><c r="C2"><v>10</v></c></row>'
            .'<row r="3"><c r="A3" t="inlineStr"><is><t>Suporte metálico</t></is></c><c r="C3"><v>3</v></c></row>'
            .'<row r="4"></row>'
            .'<row r="5"><c r="A5" t="inlineStr"><is><t>Controle universal</t></is></c><c r="B5"><v>80</v></c></row>'
            .'</sheetData></worksheet>');
        $zip->close();

        return $path;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function geminiBody(array $data): array
    {
        return [
            'candidates' => [[
                'content' => ['role' => 'model', 'parts' => [['text' => json_encode($data)]]],
                'finishReason' => 'STOP',
            ]],
        ];
    }
}
