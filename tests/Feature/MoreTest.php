<?php

namespace Tests\Feature;

use App\Models\WhatsAppAccount;
use App\Support\Ai\BusinessKnowledge;
use App\Support\Demo\AssistantSettingsRepository;
use App\Support\Demo\BusinessRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MoreTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string, string}>
     */
    public static function pages(): array
    {
        return [
            'mais' => ['mais', 'Mais'],
            'perfil' => ['mais.perfil', 'Perfil do negócio'],
            'assistente' => ['mais.assistente', 'Como o assistente trabalha'],
            'configurações' => ['mais.configuracoes', 'Configurações'],
            'ajuda' => ['mais.ajuda', 'Ajuda e suporte'],
        ];
    }

    #[DataProvider('pages')]
    public function test_every_option_of_more_is_reachable(string $routeName, string $title): void
    {
        $this->signIn();

        $this->get(route($routeName))
            ->assertOk()
            ->assertSee('<title>'.$title.' · ServiceFlow</title>', false);
    }

    public function test_more_lists_every_area(): void
    {
        Livewire::test('pages::more.index')
            ->assertSee('Maycon Climatização')
            ->assertSee('Ele já sabe 0 de 11 coisas')
            ->assertSee('Escreve a resposta e você decide se envia')
            ->assertSee('Ainda não conectado')
            ->assertSee([route('conhecimento'), route('mais.assistente'), route('mais.perfil'), route('mais.configuracoes'), route('mais.ajuda'), route('whatsapp.conexao')], false)
            ->assertSee([route('clientes.index'), route('orcamentos.index'), route('ordens-de-servico.index'), route('financeiro.index'), route('relatorios.index')], false)
            ->assertSee(['Seu dinheiro', 'Financeiro', 'Relatórios'])
            ->assertDontSee('Em breve')
            ->assertDontSee('Equipe');
    }

    public function test_business_profile_is_validated_and_saved(): void
    {
        Livewire::test('pages::more.profile')
            ->assertSet('businessName', 'Maycon Climatização')
            ->set('ownerName', '')
            ->set('phone', '1234')
            ->call('save')
            ->assertHasErrors(['ownerName' => 'required', 'phone'])
            ->set('ownerName', 'Ana Paula Costa')
            ->set('phone', '(11) 91234-5678')
            ->set('businessName', 'Ana Elétrica')
            ->set('activity', 'Eletricista')
            ->set('areas', [])
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Pronto, perfil salvo!');

        $profile = app(BusinessRepository::class)->profile();
        $this->assertSame('Ana', $profile['owner_first_name']);
        $this->assertSame('Ana Elétrica', $profile['business_name']);
        $this->assertSame('Eletricista', $profile['activity']);
        $this->assertSame($profile['city'], $profile['region']);
    }

    public function test_served_places_are_added_and_removed_as_tags(): void
    {
        Livewire::test('pages::more.profile')
            ->assertSet('areas', ['Campinas', 'Sumaré', 'Hortolândia', 'Valinhos'])
            ->set('newArea', 'Paulínia, sumaré')
            ->call('addArea')
            ->assertSet('newArea', '')
            ->assertSet('areas', ['Campinas', 'Sumaré', 'Hortolândia', 'Valinhos', 'Paulínia'])
            ->call('removeArea', 0)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('Sumaré, Hortolândia, Valinhos e Paulínia', app(BusinessRepository::class)->profile()['region']);
    }

    public function test_business_details_are_validated_saved_and_reach_the_assistant(): void
    {
        Livewire::test('pages::more.profile')
            ->set('document', '12.345')
            ->set('zipCode', '130')
            ->call('save')
            ->assertHasErrors(['document' => 'regex', 'zipCode' => 'regex'])
            ->set('legalName', 'Maycon Silva Climatização LTDA')
            ->set('document', '12.345.678/0001-90')
            ->set('instagram', 'https://www.instagram.com/mayconclima/')
            ->set('facebook', 'facebook.com/mayconclima')
            ->set('website', 'www.mayconclima.com.br')
            ->set('zipCode', '13010-000')
            ->set('street', 'Rua das Flores')
            ->set('addressNumber', '120')
            ->set('addressComplement', 'Sala 2')
            ->set('neighborhood', 'Centro')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('instagram', '@mayconclima');

        $profile = app(BusinessRepository::class)->profile();
        $this->assertSame('12.345.678/0001-90', $profile['document']);
        $this->assertFalse($profile['share_address']);

        $knowledge = app(BusinessKnowledge::class)->describe($profile, [], [], []);
        $this->assertStringContainsString('Razão social: Maycon Silva Climatização LTDA', $knowledge);
        $this->assertStringContainsString('Instagram: @mayconclima', $knowledge);
        $this->assertStringContainsString('Endereço: Rua das Flores, 120, Sala 2 - Centro - Campinas - SP - CEP 13010-000', $knowledge);
        $this->assertStringContainsString('não passe ao cliente', $knowledge);

        Livewire::test('pages::more.profile')
            ->assertSet('street', 'Rua das Flores')
            ->assertSet('shareAddress', false)
            ->set('shareAddress', true)
            ->call('save');

        $knowledge = app(BusinessKnowledge::class)->describe(app(BusinessRepository::class)->profile(), [], [], []);
        $this->assertStringContainsString('O cliente pode ir até este endereço', $knowledge);
    }

    public function test_a_permission_only_changes_after_confirmation(): void
    {
        $component = Livewire::test('pages::more.assistant')
            ->assertSee('Informar seus preços')
            ->assertSee('Dar desconto')
            ->call('togglePermission', 'inform_prices')
            ->assertDispatched('open-modal', name: 'confirmar-mudanca')
            ->assertSee('Não deixar ele informar seus preços?')
            ->call('cancel');

        $this->assertTrue(app(AssistantSettingsRepository::class)->permissions()['inform_prices']);

        $component->call('togglePermission', 'inform_prices')
            ->call('confirm')
            ->assertSee('Pronto, mudança salva.');

        $this->assertFalse(app(AssistantSettingsRepository::class)->permissions()['inform_prices']);
    }

    public function test_unknown_permission_is_ignored(): void
    {
        Livewire::test('pages::more.assistant')
            ->call('togglePermission', 'dar_desconto')
            ->assertSet('pending', null);
    }

    public function test_denied_permissions_and_provider_only_decisions_reach_the_ai(): void
    {
        $permissions = AssistantSettingsRepository::resolve(['inform_prices' => false]);
        $text = app(BusinessKnowledge::class)->describe(['business_name' => 'Clima Bom'], [], [], [], $permissions);

        $this->assertStringContainsString('## Permissões dadas pelo prestador', $text);
        $this->assertStringContainsString('NÃO pode: informar os preços cadastrados.', $text);
        $this->assertStringContainsString('Pode: cumprimentar o cliente e se apresentar;', $text);
        $this->assertStringContainsString('dar desconto', $text);
    }

    public function test_copilot_needs_a_connected_whatsapp(): void
    {
        Livewire::test('pages::more.assistant')
            ->assertSee('Conecte seu WhatsApp para usar')
            ->call('chooseMode', 'copilot')
            ->assertSet('pending', null)
            ->assertNotDispatched('open-modal');
    }

    public function test_with_whatsapp_connected_the_copilot_mode_and_permissions_are_saved_in_the_organization(): void
    {
        config(['services.whatsapp.live_mode' => true]);
        $account = WhatsAppAccount::factory()->create();

        Livewire::test('pages::more.assistant')
            ->assertDontSee('Conecte seu WhatsApp para usar')
            ->call('chooseMode', 'copilot')
            ->assertSee('Deixar o assistente responder sozinho?')
            ->call('confirm')
            ->assertSee('Pronto! Agora ele responde sozinho o que já sabe.')
            ->call('togglePermission', 'greet')
            ->call('confirm');

        $organization = $account->organization->refresh();
        $this->assertTrue($organization->auto_reply);
        $this->assertFalse($organization->assistant_permissions['greet']);
        $this->assertStringContainsString('NÃO pode: cumprimentar o cliente', app(BusinessKnowledge::class)->forOrganization($organization));

        Livewire::test('pages::more.assistant')
            ->call('chooseMode', 'assistant')
            ->assertSee('Voltar a revisar as respostas?')
            ->call('confirm');

        $this->assertFalse($account->organization->refresh()->auto_reply);
    }

    public function test_sign_out_asks_for_confirmation_and_leaves_the_account(): void
    {
        $this->signIn();

        Livewire::test('pages::more.settings')
            ->assertSee('Sair da conta')
            ->call('signOut')
            ->assertRedirect(route('boas-vindas'));

        $this->assertGuest();
        $this->get(route('inicio'))->assertRedirect(route('entrar'));
    }

    public function test_demo_data_can_be_restored_without_leaving_the_account(): void
    {
        $user = $this->signIn();
        app(BusinessRepository::class)->update(['business_name' => 'Outro nome']);

        Livewire::test('pages::more.settings')
            ->assertSee('Voltar os dados de exemplo ao começo')
            ->call('restoreDemo')
            ->assertRedirect(route('mais.configuracoes'));

        $this->assertSame('Maycon Climatização', app(BusinessRepository::class)->profile()['business_name']);
        $this->assertAuthenticatedAs($user);
    }

    public function test_restoring_demo_is_not_offered_with_a_real_whatsapp(): void
    {
        config(['services.whatsapp.live_mode' => true]);
        WhatsAppAccount::factory()->create();

        Livewire::test('pages::more.settings')
            ->assertDontSee('Voltar os dados de exemplo ao começo')
            ->call('restoreDemo')
            ->assertNoRedirect();
    }

    public function test_help_answers_common_questions_with_shortcuts(): void
    {
        Livewire::test('pages::more.help')
            ->assertSee('Ele pode inventar um preço ou um horário?')
            ->assertSee('Precisa de você')
            ->assertSee([route('conhecimento'), route('mais.assistente'), route('whatsapp.conexao'), route('orcamentos.create')], false);
    }

    public function test_help_explains_how_to_note_payments_and_expenses(): void
    {
        $this->signIn();

        $this->get(route('mais.ajuda'))
            ->assertOk()
            ->assertSee('O cliente me pagou. Onde eu anoto?')
            ->assertSee('Como anoto um gasto, como gasolina ou material?')
            ->assertSee('Como sei quem ainda me deve?')
            ->assertSee([route('ordens-de-servico.index'), route('financeiro.gastos.create'), route('financeiro.index')], false);
    }
}
