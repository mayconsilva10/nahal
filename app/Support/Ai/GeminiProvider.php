<?php

namespace App\Support\Ai;

use App\Enums\UsageEventType;
use App\Support\UsageMeter;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Provedor Google Gemini (API generateContent).
 *
 * Toda chamada pede a resposta no idioma do assistente da organização (AiContext) e fica anotada como uso dela.
 */
class GeminiProvider implements AiProvider
{
    private const BASE_URL = 'https://generativelanguage.googleapis.com/v1beta';

    private const TIMEOUT_SECONDS = 40;

    public function __construct(
        private ?string $apiKey,
        private string $model,
        private AiContext $context,
        private UsageMeter $usage,
    ) {}

    public function name(): string
    {
        return 'Gemini';
    }

    public function isConfigured(): bool
    {
        return filled($this->apiKey);
    }

    /**
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    public function generateJson(string $instructions, string $prompt, array $schema): array
    {
        $text = $this->generate([
            'system_instruction' => ['parts' => [['text' => trim($instructions).' '.$this->context->languageInstruction()]]],
            'contents' => [['role' => 'user', 'parts' => [['text' => $prompt]]]],
            'generationConfig' => [
                'temperature' => 0.3,
                'responseMimeType' => 'application/json',
                'responseSchema' => $this->toGeminiSchema($schema),
            ],
        ]);

        $data = json_decode($text, true);

        if (! is_array($data)) {
            throw new AiRequestFailed('O Gemini devolveu uma resposta que não é JSON válido.');
        }

        return $data;
    }

    public function transcribe(string $audio, string $mimeType, string $context = ''): string
    {
        $instruction = "Transcreva fielmente o que a pessoa fala neste áudio. A língua esperada é {$this->context->languageName()}; "
            .'se ela falar em outra língua, transcreva na língua falada, sem traduzir. '
            .'Devolva somente o texto falado, sem comentários. Se não houver fala compreensível, devolva um texto vazio.';

        if ($context !== '') {
            $instruction .= " Contexto: a pessoa está respondendo à pergunta \"{$context}\".";
        }

        return trim($this->generate([
            'contents' => [[
                'role' => 'user',
                'parts' => [
                    ['text' => $instruction],
                    ['inline_data' => ['mime_type' => $mimeType, 'data' => base64_encode($audio)]],
                ],
            ]],
            'generationConfig' => ['temperature' => 0],
        ]));
    }

    public function describe(string $file, string $mimeType, string $instruction): string
    {
        return trim($this->generate([
            'contents' => [[
                'role' => 'user',
                'parts' => [
                    ['text' => trim($instruction).' '.$this->context->languageInstruction()],
                    ['inline_data' => ['mime_type' => $mimeType, 'data' => base64_encode($file)]],
                ],
            ]],
            'generationConfig' => ['temperature' => 0.2],
        ]));
    }

    /**
     * Envia a requisição e devolve o texto da primeira resposta.
     *
     * @param  array<string, mixed>  $payload
     */
    private function generate(array $payload): string
    {
        if (! $this->isConfigured()) {
            throw new AiRequestFailed('A chave do Gemini não está configurada.');
        }

        try {
            $response = $this->client()->post("/models/{$this->model}:generateContent", $payload);
        } catch (ConnectionException $exception) {
            throw new AiRequestFailed('Não foi possível conectar ao Gemini.', previous: $exception);
        }

        if ($response->failed()) {
            throw new AiRequestFailed($this->errorMessage($response));
        }

        $parts = $response->json('candidates.0.content.parts', []);
        $text = collect(is_array($parts) ? $parts : [])->pluck('text')->filter()->implode('');

        if ($text === '' && $response->json('candidates.0.finishReason') !== 'STOP') {
            throw new AiRequestFailed('O Gemini não devolveu conteúdo.');
        }

        $tokens = $response->json('usageMetadata.totalTokenCount');
        $this->usage->record($this->context->organization(), UsageEventType::AiCall, tokens: is_numeric($tokens) ? (int) $tokens : null);

        return $text;
    }

    private function client(): PendingRequest
    {
        return Http::baseUrl(self::BASE_URL)
            ->withHeaders(['x-goog-api-key' => (string) $this->apiKey])
            ->acceptJson()
            ->timeout(self::TIMEOUT_SECONDS);
    }

    private function errorMessage(Response $response): string
    {
        return sprintf('Gemini respondeu %d: %s', $response->status(), $response->json('error.message', 'erro desconhecido'));
    }

    /**
     * Converte o JSON Schema básico para o formato do Gemini (tipos em maiúsculas).
     *
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    private function toGeminiSchema(array $schema): array
    {
        if (isset($schema['type']) && is_string($schema['type'])) {
            $schema['type'] = strtoupper($schema['type']);
        }

        if (isset($schema['properties']) && is_array($schema['properties'])) {
            $schema['properties'] = array_map(fn (array $property): array => $this->toGeminiSchema($property), $schema['properties']);
        }

        if (isset($schema['items']) && is_array($schema['items'])) {
            $schema['items'] = $this->toGeminiSchema($schema['items']);
        }

        return $schema;
    }
}
