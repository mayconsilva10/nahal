<?php

namespace Tests\Feature;

use App\Models\TriageScript;
use App\Models\WhatsAppAccount;
use App\Support\Demo\TriageScriptRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class TriageScriptsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->signIn();
    }

    private const GEMINI_URL = 'generativelanguage.googleapis.com/*';

    public function test_more_page_links_to_the_triage_scripts(): void
    {
        $this->get(route('mais'))
            ->assertOk()
            ->assertSee('Ficha de triagem')
            ->assertSee(route('triagem.index'), false);
    }

    public function test_index_lists_scripts_and_turns_them_on_and_off(): void
    {
        $this->get(route('triagem.index'))
            ->assertOk()
            ->assertSee('<title>Ficha de triagem · ServiceFlow</title>', false)
            ->assertSee('Instalação de ar-condicionado')
            ->assertSee('6 perguntas');

        Livewire::test('pages::triage.index')
            ->call('toggle', 1)
            ->assertSee('O assistente parou de usar a ficha “Instalação de ar-condicionado”.');

        $this->assertTrue(app(TriageScriptRepository::class)->active()->isEmpty());
    }

    public function test_create_from_a_template_suggested_for_the_activity(): void
    {
        $component = Livewire::test('pages::triage.form')
            ->assertSee('Comece com um modelo')
            ->assertDontSee('Conte do seu jeito')
            ->assertSeeInOrder(['Instalação de ar-condicionado', 'Para você', 'Ação trabalhista']);

        $component->call('useTemplate', 'trabalhista')
            ->assertSet('step', 'edit')
            ->assertSet('name', 'Ação trabalhista')
            ->assertSee('O documento (CPF) é conferido e aparece escondido na ficha.')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('triagem.index'));

        $script = app(TriageScriptRepository::class)->all()->firstWhere('name', 'Ação trabalhista');
        $this->assertSame(['nome_completo', 'cpf', 'nome_da_empresa', 'data_em_que_saiu_da_empresa', 'tinha_carteira_assinada', 'como_foi_a_saida'], array_column($script['fields'], 'key'));
        $this->assertSame('Saiu da empresa há mais de 2 anos.', $script['reject_when']);
        $this->assertTrue($script['active']);
    }

    public function test_blank_script_is_validated_and_fields_can_be_reordered(): void
    {
        Livewire::test('pages::triage.form')
            ->call('startBlank')
            ->call('save')
            ->assertHasErrors(['name' => 'required', 'fields.0.label' => 'required'])
            ->set('name', 'Limpeza')
            ->set('fields.0.label', 'Bairro')
            ->call('addField')
            ->set('fields.1.label', 'Tipo de imóvel')
            ->set('fields.1.type', 'opcoes')
            ->call('save')
            ->assertHasErrors(['fields.1.options_text' => 'required_if'])
            ->set('fields.1.options_text', 'Casa, Apartamento')
            ->call('moveFieldUp', 1)
            ->assertSet('fields.0.label', 'Tipo de imóvel')
            ->call('save')
            ->assertHasNoErrors();

        $script = app(TriageScriptRepository::class)->all()->firstWhere('name', 'Limpeza');
        $this->assertSame(['tipo_de_imovel', 'bairro'], array_column($script['fields'], 'key'));
        $this->assertSame(['Casa', 'Apartamento'], $script['fields'][0]['options']);
    }

    public function test_edit_and_delete_a_script(): void
    {
        Livewire::test('pages::triage.form', ['script' => 1])
            ->assertSet('step', 'edit')
            ->assertSet('name', 'Instalação de ar-condicionado')
            ->set('rejectWhen', 'Fora de Campinas.')
            ->call('removeField', 5)
            ->call('save')
            ->assertRedirect(route('triagem.index'));

        $script = app(TriageScriptRepository::class)->find(1);
        $this->assertSame('Fora de Campinas.', $script['reject_when']);
        $this->assertCount(5, $script['fields']);

        Livewire::test('pages::triage.form', ['script' => 1])->call('delete')->assertRedirect(route('triagem.index'));
        $this->assertNull(app(TriageScriptRepository::class)->find(1));

        $this->get(route('triagem.edit', 99))->assertNotFound();
    }

    public function test_with_ai_the_script_is_built_from_what_the_professional_says(): void
    {
        config(['services.gemini.key' => 'test-key']);
        Http::fake([self::GEMINI_URL => Http::response(['candidates' => [[
            'content' => ['role' => 'model', 'parts' => [['text' => json_encode([
                'name' => 'Ação trabalhista',
                'fields' => [
                    ['label' => 'Nome completo', 'type' => 'texto', 'required' => true, 'options' => []],
                    ['label' => 'CPF', 'type' => 'cpf', 'required' => true, 'options' => []],
                    ['label' => 'Quando saiu', 'type' => 'data', 'required' => true, 'options' => []],
                ],
                'accept_when' => '',
                'reject_when' => 'Saiu há mais de 2 anos.',
            ])]]],
            'finishReason' => 'STOP',
        ]]])]);

        Livewire::test('pages::triage.form')
            ->assertSee('Conte do seu jeito')
            ->call('build')
            ->assertHasErrors(['description' => 'required'])
            ->set('description', 'Preciso do nome, CPF e quando saiu. Se saiu há mais de 2 anos não dá.')
            ->call('build')
            ->assertSet('step', 'edit')
            ->assertSet('name', 'Ação trabalhista')
            ->assertSet('fields.1.type', 'cpf')
            ->assertSet('rejectWhen', 'Saiu há mais de 2 anos.');

        Http::assertSent(fn (Request $request): bool => str_contains($request['contents'][0]['parts'][0]['text'], 'Preciso do nome, CPF')
            && str_contains($request['system_instruction']['parts'][0]['text'], 'Não invente perguntas'));
    }

    public function test_when_the_ai_fails_the_professional_can_use_a_template(): void
    {
        config(['services.gemini.key' => 'test-key']);
        Http::fake([self::GEMINI_URL => Http::response([], 500)]);

        Livewire::test('pages::triage.form')
            ->set('description', 'Preciso do nome e do bairro')
            ->call('build')
            ->assertSet('step', 'start')
            ->assertSee('Não consegui montar a ficha agora.');
    }

    public function test_with_a_connected_number_scripts_are_saved_for_the_organization(): void
    {
        config(['services.whatsapp.live_mode' => true]);
        $organization = WhatsAppAccount::factory()->create()->organization;
        $this->signIn($organization);
        TriageScript::factory()->create(['name' => 'Ficha de outra empresa']);

        $this->get(route('triagem.index'))
            ->assertSee('Nenhuma ficha ainda')
            ->assertDontSee('Ficha de outra empresa');

        Livewire::test('pages::triage.form')
            ->call('useTemplate', 'previdenciario')
            ->call('save')
            ->assertRedirect(route('triagem.index'));

        $script = $organization->triageScripts()->sole();
        $this->assertSame('Aposentadoria e INSS', $script->name);
        $this->assertSame('cpf', $script->fields[1]['type']);
    }
}
