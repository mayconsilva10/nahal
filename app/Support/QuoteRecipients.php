<?php

namespace App\Support;

/**
 * Para quem o orçamento é feito e como ele chega ao cliente.
 *
 * Na demonstração, os clientes fictícios e a conversa simulada; com o WhatsApp conectado, os contatos
 * reais da organização e o envio de verdade pela conversa.
 *
 * Cliente: {id: int, name: string, phone: string, details: ?string, interest: ?string, url: ?string}.
 */
interface QuoteRecipients
{
    /**
     * Clientes cujo nome ou telefone combina com a busca. Sem busca, os de contato mais recente.
     *
     * @return list<array{id: int, name: string, phone: string, details: ?string, interest: ?string, url: ?string}>
     */
    public function search(string $term, int $limit = 8): array;

    /**
     * Há pelo menos um cliente para escolher.
     */
    public function hasAny(): bool;

    /**
     * @return array{id: int, name: string, phone: string, details: ?string, interest: ?string, url: ?string}|null
     */
    public function find(int $clientId): ?array;

    /**
     * Endereço para cadastrar um cliente novo, ou nulo quando os clientes chegam sozinhos (pelo WhatsApp).
     */
    public function createUrl(): ?string;

    /**
     * Cliente e conversa a partir dos atalhos ?cliente= e ?conversa= (a conversa só vale se for do cliente).
     *
     * @return array{client_id: ?int, conversation_id: ?int}
     */
    public function resolveLink(?int $clientId, ?int $conversationId): array;

    /**
     * Conversa ligada ao orçamento ou, se não houver, a conversa mais recente do cliente.
     *
     * @return array{id: int}|null
     */
    public function conversationFor(int $clientId, ?int $conversationId): ?array;

    /**
     * Motivo pelo qual não dá para enviar agora (ex.: janela de 24 h fechada), ou nulo se dá.
     */
    public function deliveryProblem(int $clientId, ?int $conversationId): ?string;

    /**
     * Manda a mensagem para o cliente.
     *
     * @throws QuoteDeliveryFailed
     */
    public function deliver(int $clientId, ?int $conversationId, string $message): void;

    /**
     * Registra que o cliente fechou negócio.
     */
    public function markAsActiveClient(int $clientId): void;
}
