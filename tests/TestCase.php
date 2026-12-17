<?php

namespace Tests;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;

abstract class TestCase extends BaseTestCase
{
    /**
     * Entra no sistema como prestador.
     *
     * - Usuário informado: entra com ele.
     * - Organização informada: cria um usuário dela e entra (modo real, com o número conectado da organização).
     * - Nada informado: novo usuário com a própria organização, que vê a demonstração. Em testes sem banco
     *   (sem RefreshDatabase), o usuário fica só em memória e sem organização.
     */
    protected function signIn(User|Organization|null $user = null): User
    {
        if ($user instanceof Organization) {
            $user = User::factory()->for($user)->create();
        }

        $user ??= $this->usesDatabase()
            ? User::factory()->create()
            : User::factory()->make(['organization_id' => null])->forceFill(['id' => 1]);

        $this->actingAs($user);
        $this->app->forgetScopedInstances();

        return $user;
    }

    /**
     * Nenhuma frase portuguesa conhecida (das traduções, com 12 letras ou mais e diferente em espanhol) aparece inteira na tela.
     * Os atributos value e os dados do Livewire (valores guardados, como a situação do cliente) ficam de fora: não são texto da tela.
     */
    protected function assertNoPortuguese(TestResponse|string $response): void
    {
        $spanish = json_decode(File::get(lang_path('es.json')), true, flags: JSON_THROW_ON_ERROR);
        $html = preg_replace('/\s(?:value|wire:snapshot|wire:effects)="[^"]*"/', '', is_string($response) ? $response : $response->getContent());

        $found = collect($spanish)
            ->filter(fn (string $translation, string $portuguese): bool => $translation !== $portuguese && mb_strlen($portuguese) >= 12 && ! str_contains($portuguese, ':'))
            ->keys()
            ->flatMap(fn (string $portuguese): array => explode('|', $portuguese))
            ->filter(fn (string $portuguese): bool => (bool) preg_match('/(?<!\pL)'.preg_quote(e($portuguese), '/').'(?!\pL)/u', $html))
            ->values()
            ->all();

        $this->assertSame([], $found, 'Textos em português numa tela em espanhol.');
    }

    private function usesDatabase(): bool
    {
        return in_array(RefreshDatabase::class, class_uses_recursive(static::class), true);
    }
}
