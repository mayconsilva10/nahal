<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Support\Localization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class LocalizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_json_translation_key_exists_in_all_languages(): void
    {
        $keysByLocale = [];

        foreach (array_keys(Localization::locales()) as $locale) {
            $path = lang_path("{$locale}.json");
            $this->assertFileExists($path);
            $keysByLocale[$locale] = array_keys(json_decode(File::get($path), true, flags: JSON_THROW_ON_ERROR));
        }

        $this->assertSameKeysInAllLocales($keysByLocale, 'JSON');
    }

    public function test_every_php_translation_key_exists_in_all_languages(): void
    {
        $locales = array_keys(Localization::locales());
        $files = collect($locales)
            ->flatMap(fn (string $locale): array => array_map(fn (string $path): string => basename($path), File::glob(lang_path("{$locale}/*.php"))))
            ->unique();

        $this->assertNotEmpty($files);

        foreach ($files as $file) {
            $keysByLocale = [];

            foreach ($locales as $locale) {
                $path = lang_path("{$locale}/{$file}");
                $this->assertFileExists($path, "Falta {$locale}/{$file}.");
                $keysByLocale[$locale] = array_keys(Arr::dot(require $path));
            }

            $this->assertSameKeysInAllLocales($keysByLocale, $file);
        }
    }

    public function test_guest_sees_the_browser_language(): void
    {
        $this->get(route('entrar'), ['Accept-Language' => 'es-MX,es;q=0.9,en;q=0.8'])->assertOk();

        $this->assertSame('es', app()->getLocale());
    }

    public function test_guest_with_an_unsupported_language_falls_back_to_portuguese(): void
    {
        $this->get(route('entrar'), ['Accept-Language' => 'fr-FR,en;q=0.8'])->assertOk();

        $this->assertSame('pt_BR', app()->getLocale());
        $this->assertSame('pt_BR', config('app.fallback_locale'));
    }

    public function test_signed_in_user_sees_their_own_language_whatever_the_browser(): void
    {
        $this->signIn(User::factory()->create(['locale' => 'es']));

        $this->get(route('mais.configuracoes'), ['Accept-Language' => 'pt-BR'])
            ->assertOk()
            ->assertSee('Idioma')
            ->assertSee('Español');

        $this->assertSame('es', app()->getLocale());
    }

    public function test_existing_organizations_default_to_brazil(): void
    {
        $organization = Organization::create(['name' => 'Negócio antigo'])->refresh();

        $this->assertSame('BR', $organization->country);
        $this->assertSame('BRL', $organization->currency);
        $this->assertSame('America/Sao_Paulo', $organization->timezone);
        $this->assertSame('pt_BR', $organization->assistant_locale);
        $this->assertSame('pt_BR', User::factory()->create()->refresh()->locale);
    }

    public function test_portuguese_registration_preselects_brazil(): void
    {
        $this->registerUntilLastStep()
            ->assertSet('country', 'BR')
            ->assertSee('Em qual país você trabalha?')
            ->call('nextStep')
            ->assertHasNoErrors()
            ->assertSet('step', 5);

        $user = User::query()->sole();
        $this->assertSame('pt_BR', $user->locale);
        $this->assertSame('BR', $user->organization->country);
        $this->assertSame('BRL', $user->organization->currency);
        $this->assertSame('pt_BR', $user->organization->assistant_locale);
    }

    public function test_spanish_registration_asks_for_the_country_and_saves_its_settings(): void
    {
        app()->setLocale('es');

        $this->registerUntilLastStep()
            ->assertSet('locale', 'es')
            ->assertSet('country', '')
            ->assertSee('¿En qué país trabajas?')
            ->assertSee('España')
            ->call('nextStep')
            ->assertHasErrors(['country'])
            ->assertSee('Elige el país donde trabajas.')
            ->set('country', 'ES')
            ->set('phone', '612 34 56 78')
            ->call('nextStep')
            ->assertHasNoErrors()
            ->assertSet('step', 5);

        $user = User::query()->sole();
        $this->assertSame('es', $user->locale);
        $this->assertSame('ES', $user->organization->country);
        $this->assertSame('EUR', $user->organization->currency);
        $this->assertSame('Europe/Madrid', $user->organization->timezone);
        $this->assertSame('es', $user->organization->assistant_locale);
        $this->assertSame('Electricista', $user->organization->activity);
    }

    public function test_registration_rejects_an_unsupported_country(): void
    {
        $this->registerUntilLastStep()
            ->set('country', 'US')
            ->call('nextStep')
            ->assertHasErrors(['country'])
            ->assertSet('step', 4);

        $this->assertSame(0, User::query()->count());
    }

    public function test_user_changes_the_language_in_settings(): void
    {
        $user = $this->signIn();

        Livewire::test('pages::more.settings')
            ->assertSee('Português')
            ->assertSee('Español')
            ->call('changeLocale', 'es')
            ->assertRedirect(route('mais.configuracoes'));

        $this->assertSame('es', $user->refresh()->locale);
        $this->assertSame('¡Listo! Ahora las pantallas están en español.', session('locale_notice'));
    }

    public function test_changing_the_language_ignores_unsupported_languages_and_touches_only_the_signed_in_user(): void
    {
        $user = $this->signIn();
        $otherUser = User::factory()->create(['locale' => 'pt_BR']);

        Livewire::test('pages::more.settings')
            ->call('changeLocale', 'fr')
            ->assertNoRedirect();

        $this->assertSame('pt_BR', $user->refresh()->locale);

        Livewire::test('pages::more.settings')->call('changeLocale', 'es');

        $this->assertSame('es', $user->refresh()->locale);
        $this->assertSame('pt_BR', $otherUser->refresh()->locale);
    }

    /**
     * Preenche os passos 1 a 3 e a cidade do passo 4, sem enviar o último passo.
     */
    private function registerUntilLastStep(): Testable
    {
        return Livewire::test('pages::auth.register')
            ->set('name', 'Ana Paula Costa')
            ->set('phone', '(11) 98765-4321')
            ->set('email', 'ana@exemplo.com')
            ->set('password', 'senha-forte-1')
            ->set('password_confirmation', 'senha-forte-1')
            ->set('businessName', 'Ana Elétrica')
            ->set('activity', __('Eletricista'))
            ->set('city', 'Madrid')
            ->set('step', 4);
    }

    /**
     * @param  array<string, list<string|int>>  $keysByLocale
     */
    private function assertSameKeysInAllLocales(array $keysByLocale, string $source): void
    {
        $allKeys = array_unique(array_merge(...array_values($keysByLocale)));

        foreach ($keysByLocale as $locale => $keys) {
            $missing = array_values(array_diff($allKeys, $keys));
            $this->assertSame([], $missing, "Chaves de {$source} faltando em {$locale}: ".implode(', ', $missing));
        }
    }
}
