<?php

namespace Tests\Feature;

use App\Support\Demo\BusinessRepository;
use App\Support\Demo\ClientRepository;
use App\Support\Demo\ConversationRepository;
use App\Support\Demo\DemoStore;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class DemoDataTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::create(2026, 12, 12, 10, 0));
    }

    public function test_clients_come_from_demo_seed(): void
    {
        $clients = app(ClientRepository::class)->all();

        $this->assertCount(7, $clients);
        $this->assertSame('Carlos Souza', $clients->first()['name']);
        $this->assertSame('Rua das Palmeiras, 120', app(ClientRepository::class)->findOrFail(1)['address']);
    }

    public function test_changes_are_kept_in_the_session(): void
    {
        $clients = app(ClientRepository::class);

        $created = $clients->save(['name' => 'Ana Paula Costa', 'phone' => '(19) 99000-1122', 'status' => 'Novo contato']);
        $clients->save(['id' => 1, 'status' => 'Cliente ativo']);
        $clients->delete(7);

        $this->assertSame(8, $created['id']);
        $this->assertSame('Ana Paula Costa', $clients->find(8)['name']);
        $this->assertSame('Cliente ativo', $clients->find(1)['status']);
        $this->assertSame('Carlos Souza', $clients->find(1)['name']);
        $this->assertNull($clients->find(7));
        $this->assertCount(7, $clients->all());

        app(DemoStore::class)->reset();

        $this->assertCount(7, $clients->all());
        $this->assertSame('Em negociação', $clients->find(1)['status']);
    }

    public function test_conversations_are_sorted_by_latest_message(): void
    {
        $conversations = app(ConversationRepository::class);
        $latest = $conversations->latest();

        $this->assertSame('Carlos Souza', $latest->first()['contact_name']);
        $this->assertSame('Marcos Silva', $latest->last()['contact_name']);
        $this->assertSame(4, $conversations->unreadTotal());
        $this->assertTrue($conversations->lastMessage($latest->first())['sent_at']->isToday());
    }

    public function test_business_profile_can_be_updated_during_session(): void
    {
        $business = app(BusinessRepository::class);

        $this->assertSame('Maycon', $business->profile()['owner_first_name']);

        $business->update(['business_name' => 'Maycon Refrigeração']);

        $this->assertSame('Maycon Refrigeração', $business->profile()['business_name']);
        $this->assertSame('Campinas - SP', $business->profile()['city']);
    }
}
