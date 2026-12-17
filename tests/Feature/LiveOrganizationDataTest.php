<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\Service;
use App\Models\WhatsAppAccount;
use App\Support\Ai\BusinessKnowledge;
use App\Support\ConversationInbox;
use App\Support\Demo\BusinessRepository;
use App\Support\Demo\InterviewRepository;
use App\Support\Demo\ProductRepository;
use App\Support\Demo\ServiceRepository;
use App\Support\Live\LiveServiceRepository;
use App\Support\WhatsApp\EmptyConversationInbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class LiveOrganizationDataTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.whatsapp.live_mode' => true]);
        $this->organization = WhatsAppAccount::factory()->create()->organization;
        $this->signIn($this->organization);
    }

    public function test_without_a_connected_number_the_demo_repositories_are_used(): void
    {
        config(['services.whatsapp.live_mode' => false]);
        $this->app->forgetScopedInstances();

        $this->assertNotInstanceOf(LiveServiceRepository::class, app(ServiceRepository::class));
        $this->assertSame('Maycon Climatização', app(BusinessRepository::class)->profile()['business_name']);
    }

    public function test_signed_in_user_without_a_connected_number_uses_their_own_organization(): void
    {
        $organization = Organization::factory()->create(['name' => 'Lima Advocacia', 'activity' => 'Advogado']);
        $this->signIn($organization);
        $this->app->forgetScopedInstances();

        $this->assertSame('Lima Advocacia', app(BusinessRepository::class)->profile()['business_name']);
        $this->assertSame('Advogado', app(BusinessRepository::class)->profile()['activity']);
    }

    public function test_signed_in_user_without_a_connected_number_never_sees_demo_conversations(): void
    {
        $this->signIn(Organization::factory()->create());
        $this->app->forgetScopedInstances();

        $this->assertInstanceOf(EmptyConversationInbox::class, app(ConversationInbox::class));

        $this->get(route('mensagens.index'))
            ->assertOk()
            ->assertSee('Nenhuma conversa ainda')
            ->assertSee('Conectar seu WhatsApp')
            ->assertDontSee('Patrícia Rocha')
            ->assertDontSee('Fernanda Lima');

        $this->get(route('mensagens.show', 1))->assertNotFound();

        $this->get(route('mais.configuracoes'))
            ->assertOk()
            ->assertDontSee('Você está usando dados de exemplo');
    }

    public function test_screens_open_for_a_new_organization_without_profile_or_catalog(): void
    {
        foreach (['inicio', 'entrevista', 'servicos.index', 'servicos.create', 'servicos.produtos.create', 'servicos.importar', 'mensagens.index', 'orcamentos.create', 'agenda.create'] as $route) {
            $this->get(route($route))->assertOk();
        }
    }

    public function test_catalog_shows_only_the_services_of_the_organization(): void
    {
        Service::factory()->for($this->organization)->create(['name' => 'Limpeza de split']);
        Service::factory()->create(['name' => 'Serviço de outra empresa']);

        $this->get(route('servicos.index'))
            ->assertOk()
            ->assertSee('Limpeza de split')
            ->assertDontSee('Serviço de outra empresa')
            ->assertDontSee('Higienização completa');
    }

    public function test_service_form_saves_to_the_database(): void
    {
        Livewire::test('pages::catalog.service-form')
            ->set('name', 'Instalação de split')
            ->set('category', 'Instalação')
            ->set('priceType', 'from')
            ->set('price', '450,00')
            ->set('duration', '2 horas')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('servicos.index'));

        $service = $this->organization->services()->sole();
        $this->assertSame('Instalação de split', $service->name);
        $this->assertSame(450.0, $service->price);
        $this->assertSame('from', $service->price_type);

        $services = app(ServiceRepository::class);
        $services->toggleActive($service->id);
        $this->assertFalse($service->fresh()->active);

        $services->delete($service->id);
        $this->assertDatabaseMissing('services', ['id' => $service->id]);
    }

    public function test_products_are_saved_per_organization(): void
    {
        $saved = app(ProductRepository::class)->save([
            'name' => 'Suporte metálico',
            'description' => null,
            'price' => 80.0,
            'cost' => null,
            'stock' => null,
            'availability' => 'Pronta entrega',
            'active' => true,
        ]);

        $this->assertSame('Suporte metálico', $this->organization->products()->sole()->name);
        $this->assertSame($saved, app(ProductRepository::class)->findOrFail($saved['id']));
    }

    public function test_profile_and_interview_are_stored_on_the_organization(): void
    {
        app(BusinessRepository::class)->update([
            'owner_name' => 'Ana Lima',
            'phone' => '(11) 99999-0000',
            'email' => 'ana@example.com',
            'business_name' => 'Ana Refrigeração',
            'activity' => 'Técnico de ar-condicionado',
            'city' => 'Santos - SP',
            'region' => 'Santos - SP',
        ]);

        $answers = ['services' => ['answer' => 'Instalo split', 'summary' => 'Instala split.', 'status' => 'confirmed', 'reply' => '', 'origin' => 'text']];
        app(InterviewRepository::class)->complete($answers, ['instructions' => ['Seja breve.'], 'example' => '', 'source' => 'rules']);

        $organization = $this->organization->fresh();
        $this->assertSame('Ana Refrigeração', $organization->name);
        $this->assertSame('Ana Lima', $organization->owner_name);
        $this->assertSame('Santos - SP', $organization->region);
        $this->assertSame('Instala split.', $organization->services_summary);
        $this->assertTrue($organization->interview['completed']);
        $this->assertSame(['Seja breve.'], $organization->interview['guide']['instructions']);

        $profile = app(BusinessRepository::class)->profile();
        $this->assertSame('Ana', $profile['owner_first_name']);
        $this->assertSame('Ana Refrigeração', $profile['business_name']);

        app(InterviewRepository::class)->reset();
        $this->assertTrue($this->organization->fresh()->interview['completed']);
    }

    public function test_business_details_are_stored_on_the_organization_and_reach_the_assistant(): void
    {
        app(BusinessRepository::class)->update([
            'legal_name' => 'Ana Refrigeração LTDA',
            'document' => '12.345.678/0001-90',
            'street' => 'Av. Brasil',
            'address_number' => '50',
            'share_address' => true,
        ]);

        $organization = $this->organization->fresh();
        $this->assertSame('12.345.678/0001-90', $organization->document);
        $this->assertTrue($organization->share_address);
        $this->assertSame('Ana Refrigeração LTDA', app(BusinessRepository::class)->profile()['legal_name']);

        $knowledge = app(BusinessKnowledge::class)->forOrganization($organization);
        $this->assertStringContainsString('CNPJ: 12.345.678/0001-90', $knowledge);
        $this->assertStringContainsString('Endereço: Av. Brasil, 50', $knowledge);
        $this->assertStringContainsString('O cliente pode ir até este endereço', $knowledge);
    }

    public function test_an_unfinished_interview_can_be_reset_on_the_organization(): void
    {
        $answers = ['services' => ['answer' => 'Instalo split', 'summary' => 'Instala split.', 'status' => 'confirmed', 'reply' => '', 'origin' => 'text']];
        app(InterviewRepository::class)->save('payment', $answers);

        app(InterviewRepository::class)->reset();
        $this->assertNull($this->organization->fresh()->interview);
    }
}
