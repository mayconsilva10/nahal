<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Support\Localization;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Telas de entrada, menu, Início e Mais em espanhol: sem nenhum texto em português.
 */
class TranslatedScreensTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Toda chave escrita no código com __('...') ou trans_choice('...') precisa existir nos dois idiomas.
     */
    public function test_every_translation_key_used_in_the_code_exists_in_all_languages(): void
    {
        $files = [
            ...File::allFiles(resource_path('views')),
            ...File::allFiles(app_path()),
        ];

        $missing = [];

        foreach (array_keys(Localization::locales()) as $locale) {
            $translations = json_decode(File::get(lang_path("{$locale}.json")), true, flags: JSON_THROW_ON_ERROR);

            foreach ($files as $file) {
                foreach ($this->literalKeys($file->getContents()) as $key) {
                    if (! array_key_exists($key, $translations)) {
                        $missing[] = "{$locale}: {$key} ({$file->getRelativePathname()})";
                    }
                }
            }
        }

        $this->assertSame([], array_values(array_unique($missing)), 'Chaves sem tradução.');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function guestScreens(): array
    {
        return [
            'boas-vindas' => ['boas-vindas'],
            'entrar' => ['entrar'],
            'cadastro' => ['cadastro'],
            'recuperar senha' => ['senha.recuperar'],
            'sem conexão' => ['offline'],
        ];
    }

    #[DataProvider('guestScreens')]
    public function test_guest_screen_in_spanish_has_no_portuguese_text(string $route): void
    {
        $response = $this->get(route($route), ['Accept-Language' => 'es-MX,es;q=0.9'])->assertOk();

        $response->assertSee('lang="es"', false);
        $this->assertNoPortuguese($response);
    }

    public function test_spanish_sign_in_and_sign_up_screens_show_the_key_phrases(): void
    {
        $headers = ['Accept-Language' => 'es-ES'];

        $this->get(route('boas-vindas'), $headers)->assertSee('Empezar ahora')->assertSee('Ya tengo una cuenta');
        $this->get(route('entrar'), $headers)->assertSee('Qué bueno verte de nuevo')->assertSee('Olvidé mi contraseña')->assertSee('Crear cuenta');
        $this->get(route('cadastro'), $headers)->assertSee('¿Cómo te llamamos?')->assertSee('Paso 1 de 4');
        $this->get(route('senha.recuperar'), $headers)->assertSee('¿Olvidaste tu contraseña?')->assertSee('Enviar enlace');
        $this->get(route('senha.redefinir', 'token'), $headers)->assertSee('Crea una contraseña nueva')->assertSee('Guardar contraseña nueva');
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function signedInScreens(): array
    {
        return [
            'início' => ['inicio', 'Aquí está el resumen de tu negocio.'],
            'mais' => ['mais', 'Tu asistente'],
            'configurações' => ['mais.configuracoes', 'Tu cuenta'],
            'perfil do negócio' => ['mais.perfil', 'Guardar perfil'],
            'como você entra' => ['mais.acesso', 'Crear contraseña'],
            'como o assistente trabalha' => ['mais.assistente', '¿Quién envía las respuestas?'],
            'ajuda' => ['mais.ajuda', '¿Cómo le enseño mi negocio al asistente?'],
        ];
    }

    #[DataProvider('signedInScreens')]
    public function test_signed_in_screen_in_spanish_has_no_portuguese_text(string $route, string $spanishPhrase): void
    {
        config(['services.whatsapp.live_mode' => true]);
        $organization = Organization::factory()->inCountry('MX')->create(['activity' => 'Electricista']);
        $this->signIn(User::factory()->for($organization)->create(['locale' => 'es', 'password' => null]));

        $response = $this->get(route($route), ['Accept-Language' => 'pt-BR'])->assertOk();

        $response->assertSee($spanishPhrase)->assertSee('Navegación principal')->assertSee('Más');
        $this->assertNoPortuguese($response);
    }

    public function test_complete_profile_screen_in_spanish_has_no_portuguese_text(): void
    {
        $organization = Organization::factory()->create(['pending_profile' => true]);
        $this->signIn(User::factory()->for($organization)->create(['locale' => 'es']));

        $response = $this->get(route('cadastro.completar'))->assertOk();

        $response->assertSee('Terminar registro')->assertSee('Electricista');
        $this->assertNoPortuguese($response);
    }

    public function test_password_reset_email_is_written_in_the_language_of_the_user(): void
    {
        Notification::fake();
        $user = User::factory()->create(['locale' => 'es']);

        Password::sendResetLink(['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification, array $channels, User $notifiable, ?string $locale): bool {
            $this->assertSame('es', $locale);

            app()->setLocale($locale);
            $mail = $notification->toMail($notifiable);

            $this->assertSame('Crea una contraseña nueva', $mail->subject);
            $this->assertSame('Crear contraseña nueva', $mail->actionText);

            return true;
        });
    }

    public function test_password_reset_email_stays_in_portuguese_for_portuguese_users(): void
    {
        Notification::fake();
        $user = User::factory()->create(['locale' => 'pt_BR']);

        Password::sendResetLink(['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification, array $channels, User $notifiable, ?string $locale): bool {
            app()->setLocale($locale);

            $this->assertSame('Crie uma nova senha', $notification->toMail($notifiable)->subject);

            return true;
        });
    }

    /**
     * @return list<string>
     */
    private function literalKeys(string $contents): array
    {
        preg_match_all("/(?<![\\w>])(?:__|trans_choice)\\(\\s*'((?:[^'\\\\]|\\\\.)*)'/", $contents, $matches);

        return collect($matches[1])
            ->map(fn (string $key): string => str_replace("\\'", "'", $key))
            ->reject(fn (string $key): bool => (bool) preg_match('/^[a-z_]+\.[a-z_.]+$/', $key))
            ->unique()
            ->values()
            ->all();
    }
}
