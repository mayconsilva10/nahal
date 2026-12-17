<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Organization;
use App\Models\User;
use App\Models\WhatsAppAccount;
use App\Support\Demo\BusinessRepository;
use App\Support\Phone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class PhoneFieldsByCountryTest extends TestCase
{
    use RefreshDatabase;

    public function test_mask_expression_follows_the_country_formats(): void
    {
        $this->assertSame(
            "\$input.replace(/\\D/g, '').length > 10 ? '(99) 99999-9999' : ('(99) 9999-99999')",
            Phone::maskExpression('BR'),
        );
        $this->assertSame("'999 99 99 99'", Phone::maskExpression('ES'));
        $this->assertSame("'99 9999 9999'", Phone::maskExpression('MX'));
    }

    public function test_typed_digits_are_saved_in_the_country_format(): void
    {
        $this->assertSame('(19) 99876-5432', Phone::normalize('19998765432', 'BR'));
        $this->assertSame('55 1234 5678', Phone::normalize('5512345678', 'MX'));
        $this->assertSame('300 123 4567', Phone::normalize('3001234567', 'CO'));
        $this->assertSame('612 34 56 78', Phone::normalize('612345678', 'ES'));
        $this->assertSame('+34 612 34 56 78', Phone::normalize(' +34 612 34 56 78 ', 'BR'));
    }

    public function test_registration_saves_the_whatsapp_in_the_chosen_country_format(): void
    {
        app()->setLocale('es');

        $this->registerUntilLastStep('55 1234 5678')
            ->set('country', 'MX')
            ->call('nextStep')
            ->assertHasNoErrors()
            ->assertSet('step', 5);

        $this->assertSame('55 1234 5678', User::query()->sole()->organization->phone);
    }

    public function test_registration_goes_back_when_the_whatsapp_is_not_from_the_chosen_country(): void
    {
        app()->setLocale('es');

        $this->registerUntilLastStep('(11) 98765-4321')
            ->set('country', 'ES')
            ->call('nextStep')
            ->assertHasErrors('phone')
            ->assertSee('Escribe el WhatsApp con el código de área, por ejemplo 612 34 56 78.')
            ->assertSet('step', 1);

        $this->assertSame(0, User::query()->count());
    }

    public function test_registration_shows_the_mask_and_example_of_each_country(): void
    {
        Livewire::test('pages::auth.register')
            ->assertSeeHtml('x-mask:dynamic=')
            ->assertSeeHtml('612 34 56 78')
            ->assertSeeHtml('$wire.country');
    }

    public function test_complete_profile_validates_the_whatsapp_of_the_chosen_country(): void
    {
        $user = User::factory()->for(Organization::factory()->create(['pending_profile' => true]))->create(['locale' => 'es']);
        $this->signIn($user);
        app()->setLocale('es');

        Livewire::test('pages::auth.complete-profile')
            ->set('businessName', 'Ana Eléctrica')
            ->set('activity', __(BusinessRepository::ACTIVITIES[0]))
            ->set('city', 'Madrid')
            ->set('country', 'ES')
            ->set('phone', '(19) 99876-5432')
            ->call('save')
            ->assertHasErrors('phone')
            ->assertSee('por ejemplo 612 34 56 78')
            ->set('phone', '612345678')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('finished', true);

        $this->assertSame('612 34 56 78', $user->organization->refresh()->phone);
    }

    public function test_profile_uses_the_organization_country(): void
    {
        $organization = Organization::factory()->create(['country' => 'CO', 'currency' => 'USD', 'assistant_locale' => 'es', 'timezone' => 'America/Bogota']);
        $this->signIn($organization);

        Livewire::test('pages::more.profile')
            ->assertSeeHtml('placeholder="300 123 4567"')
            ->set('phone', '(19) 99876-5432')
            ->call('save')
            ->assertHasErrors('phone')
            ->set('phone', '300 123 4567')
            ->call('save')
            ->assertHasNoErrors('phone');
    }

    public function test_client_form_accepts_local_and_international_numbers_of_the_organization_country(): void
    {
        config(['services.whatsapp.live_mode' => true]);
        $organization = WhatsAppAccount::factory()->create()->organization;
        $organization->update(['country' => 'MX', 'currency' => 'MXN', 'timezone' => 'America/Mexico_City']);
        $this->signIn($organization);

        Livewire::test('pages::clients.form')
            ->assertSeeHtml('placeholder="55 1234 5678"')
            ->set('name', 'Lucía Pérez')
            ->set('phone', '(19) 99876-5432')
            ->call('save')
            ->assertHasErrors('phone')
            ->set('phone', '5512345678')
            ->call('save')
            ->assertHasNoErrors();

        Livewire::test('pages::clients.form')
            ->set('name', 'Pablo Ruiz')
            ->set('phone', '+34 612 34 56 78')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(
            ['525512345678', '34612345678'],
            Contact::query()->where('organization_id', $organization->id)->orderBy('id')->pluck('wa_id')->all(),
        );
    }

    private function registerUntilLastStep(string $phone): Testable
    {
        return Livewire::test('pages::auth.register')
            ->set('name', 'Ana Paula Costa')
            ->set('phone', $phone)
            ->set('email', 'ana@exemplo.com')
            ->set('password', 'senha-forte-1')
            ->set('password_confirmation', 'senha-forte-1')
            ->set('businessName', 'Ana Elétrica')
            ->set('activity', __('Eletricista'))
            ->set('city', 'Madrid')
            ->set('step', 4);
    }
}
