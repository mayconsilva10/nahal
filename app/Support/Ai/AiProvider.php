<?php

namespace App\Support\Ai;

/**
 * Contrato de um provedor de IA (Gemini hoje; outros podem ser adicionados implementando esta interface).
 *
 * Os esquemas seguem o JSON Schema básico (type, properties, required, items, enum) em minúsculas;
 * cada provedor converte para o formato que a sua API espera.
 */
interface AiProvider
{
    /**
     * Nome exibido ao usuário (ex.: "Gemini").
     */
    public function name(): string;

    /**
     * Indica se o provedor tem credenciais para ser usado.
     */
    public function isConfigured(): bool;

    /**
     * Gera uma resposta estruturada que segue o esquema informado.
     *
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     *
     * @throws AiRequestFailed
     */
    public function generateJson(string $instructions, string $prompt, array $schema): array;

    /**
     * Transcreve um áudio (conteúdo binário) para texto.
     *
     * @throws AiRequestFailed
     */
    public function transcribe(string $audio, string $mimeType, string $context = ''): string;

    /**
     * Descreve o conteúdo de uma imagem ou PDF (conteúdo binário) em texto curto.
     *
     * @throws AiRequestFailed
     */
    public function describe(string $file, string $mimeType, string $instruction): string;
}
