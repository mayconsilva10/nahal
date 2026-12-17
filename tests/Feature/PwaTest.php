<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PwaTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function publicFiles(): array
    {
        return [
            'manifest' => ['manifest.webmanifest'],
            'service worker' => ['sw.js'],
            'ícone svg' => ['icons/icon.svg'],
            'ícone 192' => ['icons/icon-192.png'],
            'ícone 512' => ['icons/icon-512.png'],
            'ícone maskable' => ['icons/icon-maskable-512.png'],
            'ícone apple' => ['icons/apple-touch-icon.png'],
            'favicon' => ['favicon.ico'],
        ];
    }

    #[DataProvider('publicFiles')]
    public function test_pwa_files_exist(string $file): void
    {
        $this->assertFileExists(public_path($file));
        $this->assertGreaterThan(0, filesize(public_path($file)), "O arquivo {$file} está vazio.");
    }

    public function test_manifest_is_valid_and_describes_the_app(): void
    {
        $this->signIn();

        $manifest = json_decode((string) file_get_contents(public_path('manifest.webmanifest')), true);

        $this->assertIsArray($manifest, 'O manifest deve ser um JSON válido.');
        $this->assertSame('ServiceFlow', $manifest['name']);
        $this->assertSame('standalone', $manifest['display']);
        $this->assertSame('/inicio', $manifest['start_url']);
        $this->assertSame('/', $manifest['scope']);
        $this->assertSame('#292D32', $manifest['theme_color']);
        $this->assertSame('#F5F6F7', $manifest['background_color']);
        $this->assertSame('pt-BR', $manifest['lang']);

        $icons = collect($manifest['icons']);

        $this->assertTrue($icons->contains(fn (array $icon): bool => $icon['sizes'] === '192x192'));
        $this->assertTrue($icons->contains(fn (array $icon): bool => $icon['sizes'] === '512x512'));
        $this->assertTrue($icons->contains(fn (array $icon): bool => ($icon['purpose'] ?? null) === 'maskable'));

        foreach ($icons as $icon) {
            $this->assertFileExists(public_path(ltrim($icon['src'], '/')));
        }

        foreach ($manifest['shortcuts'] as $shortcut) {
            $this->assertSame(200, $this->get($shortcut['url'])->getStatusCode());
        }
    }

    public function test_service_worker_caches_only_static_files(): void
    {
        $serviceWorker = (string) file_get_contents(public_path('sw.js'));

        $this->assertStringContainsString("const OFFLINE_URL = '/offline'", $serviceWorker);
        $this->assertStringContainsString("'/build/'", $serviceWorker);
        $this->assertStringContainsString("requisicao.method !== 'GET'", $serviceWorker);
        $this->assertStringContainsString("requisicao.mode === 'navigate'", $serviceWorker);
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function layoutRoutes(): array
    {
        return [
            'área interna' => ['inicio', true],
            'tela de entrada' => ['boas-vindas', false],
        ];
    }

    #[DataProvider('layoutRoutes')]
    public function test_pages_link_the_manifest_and_register_the_service_worker(string $route, bool $signedIn): void
    {
        if ($signedIn) {
            $this->signIn();
        }

        $response = $this->get(route($route));

        $response->assertOk();
        $response->assertSee('rel="manifest"', false);
        $response->assertSee('/manifest.webmanifest', false);
        $response->assertSee('name="theme-color" content="#292D32"', false);
        $response->assertSee('rel="apple-touch-icon"', false);
        $response->assertSee('navigator.serviceWorker.register', false);
        $response->assertSee('/sw.js', false);
    }

    public function test_offline_page_explains_what_happened(): void
    {
        $response = $this->get(route('offline'));

        $response->assertOk();
        $response->assertSee('Você está sem internet');
        $response->assertSee('Tentar de novo');
    }
}
