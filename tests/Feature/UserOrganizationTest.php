<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\Service;
use App\Models\User;
use App\Models\WhatsAppAccount;
use App\Support\Demo\ServiceRepository;
use App\Support\Live\CurrentOrganization;
use App\Support\Live\LiveServiceRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserOrganizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_belongs_to_an_organization(): void
    {
        $user = User::factory()->create();

        $this->assertInstanceOf(Organization::class, $user->organization);
        $this->assertTrue($user->organization->users->contains($user));
    }

    public function test_account_created_with_a_social_login_has_no_password(): void
    {
        $user = User::factory()->withoutPassword()->create(['avatar_url' => 'https://example.com/foto.jpg']);

        $this->assertNull($user->fresh()->password);
        $this->assertSame('https://example.com/foto.jpg', $user->fresh()->avatar_url);
    }

    public function test_deleting_the_organization_removes_its_users(): void
    {
        $user = User::factory()->create();

        $user->organization->delete();

        $this->assertModelMissing($user);
    }

    public function test_signed_in_user_resolves_to_their_own_organization(): void
    {
        config(['services.whatsapp.live_mode' => true]);
        WhatsAppAccount::factory()->create();
        $user = $this->signIn(User::factory()->withConnectedWhatsApp()->create());

        $current = app(CurrentOrganization::class);

        $this->assertTrue($current->isLive());
        $this->assertTrue($current->get()->is($user->organization));
        $this->assertTrue($current->ofSignedInUser()->is($user->organization));
    }

    public function test_signed_in_user_never_sees_another_organization_data(): void
    {
        config(['services.whatsapp.live_mode' => true]);
        $otherOrganization = WhatsAppAccount::factory()->create()->organization;
        Service::factory()->for($otherOrganization)->create(['name' => 'Serviço de outra empresa']);
        $user = $this->signIn(User::factory()->withConnectedWhatsApp()->create());
        Service::factory()->for($user->organization)->create(['name' => 'Limpeza de split']);

        $this->get(route('servicos.index'))
            ->assertOk()
            ->assertSee('Limpeza de split')
            ->assertDontSee('Serviço de outra empresa');
    }

    public function test_signed_in_user_without_connected_number_sees_their_own_organization_not_others(): void
    {
        config(['services.whatsapp.live_mode' => true]);
        $otherOrganization = WhatsAppAccount::factory()->create()->organization;
        $user = $this->signIn();

        $current = app(CurrentOrganization::class);

        $this->assertFalse($current->isLive());
        $this->assertTrue($current->get()->is($user->organization));
        $this->assertFalse($current->get()->is($otherOrganization));
        $this->assertInstanceOf(LiveServiceRepository::class, app(ServiceRepository::class));
    }

    public function test_without_sign_in_the_first_connected_number_is_used(): void
    {
        config(['services.whatsapp.live_mode' => true]);
        $first = WhatsAppAccount::factory()->create();
        WhatsAppAccount::factory()->create();

        $current = app(CurrentOrganization::class);

        $this->assertTrue($current->get()->is($first->organization));
        $this->assertNull($current->ofSignedInUser());
    }

    public function test_signed_in_user_sees_the_demo_when_live_mode_is_off(): void
    {
        config(['services.whatsapp.live_mode' => false]);
        $this->signIn(User::factory()->withConnectedWhatsApp()->create());

        $this->assertNull(app(CurrentOrganization::class)->get());
        $this->assertNotInstanceOf(LiveServiceRepository::class, app(ServiceRepository::class));
    }
}
