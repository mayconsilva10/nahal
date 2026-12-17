<?php

namespace Tests\Feature;

use App\Enums\MessageDirection;
use App\Enums\MessageStatus;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\WhatsAppAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class WhatsAppMediaFilesTest extends TestCase
{
    use RefreshDatabase;

    private WhatsAppAccount $account;

    private Conversation $conversation;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        config(['services.whatsapp.live_mode' => true]);

        $this->account = WhatsAppAccount::factory()->create();
        $contact = Contact::factory()->create(['organization_id' => $this->account->organization_id, 'profile_name' => 'Joana']);
        $this->conversation = Conversation::factory()->for($this->account, 'whatsappAccount')->for($contact)
            ->create(['organization_id' => $this->account->organization_id]);
        Message::factory()->for($this->conversation)->create(['body' => 'Oi', 'sent_at' => now()->subMinutes(5)]);
        $this->signIn($this->account->organization);
    }

    public function test_received_photo_is_downloaded_once_and_shown_in_the_conversation(): void
    {
        $this->fakeMetaMedia('image/jpeg', 'conteudo-da-foto');
        $message = $this->receivedMedia('image', ['id' => 'MEDIA1', 'mime_type' => 'image/jpeg']);

        Livewire::test('pages::messages', ['conversation' => $this->conversation->id])
            ->assertSeeHtml('data-arquivo="image"')
            ->assertSee(route('mensagens.arquivo', $message), false);

        $response = $this->get(route('mensagens.arquivo', $message));
        $response->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertSame('conteudo-da-foto', $response->streamedContent());

        $this->get(route('mensagens.arquivo', $message))->assertOk();

        Http::assertSentCount(2);
        Storage::disk('local')->assertExists($message->fresh()->media_path);
    }

    public function test_received_document_can_be_downloaded_with_its_name(): void
    {
        $this->fakeMetaMedia('application/pdf', '%PDF-1.4');
        $message = $this->receivedMedia('document', ['id' => 'MEDIA2', 'mime_type' => 'application/pdf', 'filename' => 'orcamento.pdf']);

        $this->get(route('mensagens.arquivo', ['message' => $message, 'baixar' => 1]))
            ->assertOk()
            ->assertDownload('orcamento.pdf');
    }

    public function test_files_that_browsers_could_run_are_always_downloaded(): void
    {
        $this->fakeMetaMedia('text/html', '<script>alert(1)</script>');
        $message = $this->receivedMedia('document', ['id' => 'MEDIA3', 'mime_type' => 'text/html', 'filename' => 'pagina.html']);

        $this->get(route('mensagens.arquivo', $message))
            ->assertOk()
            ->assertDownload('pagina.html')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_files_of_other_organizations_are_not_served(): void
    {
        Http::preventStrayRequests();
        $other = Message::factory()->create(['type' => 'image', 'body' => null, 'payload' => ['type' => 'image', 'image' => ['id' => 'MEDIA4']]]);

        $this->get(route('mensagens.arquivo', $other))->assertNotFound();
    }

    public function test_media_no_longer_available_on_whatsapp_returns_not_found(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Media not found']], 404)]);
        $message = $this->receivedMedia('image', ['id' => 'MEDIA5', 'mime_type' => 'image/jpeg']);

        $this->get(route('mensagens.arquivo', $message))->assertNotFound();
    }

    public function test_document_is_uploaded_and_sent_with_caption_and_name(): void
    {
        Http::fake([
            'graph.facebook.com/*/media' => Http::response(['id' => 'UPLOADED1']),
            'graph.facebook.com/*/messages' => Http::response(['messages' => [['id' => 'wamid.FILE1']]]),
        ]);

        Livewire::test('pages::messages', ['conversation' => $this->conversation->id])
            ->set('attachment', UploadedFile::fake()->create('orcamento.pdf', 200, 'application/pdf'))
            ->set('draft', 'Segue o orçamento')
            ->call('send')
            ->assertHasNoErrors()
            ->assertSet('attachment', null)
            ->assertSet('notice', null)
            ->assertSeeHtml('data-arquivo="document"')
            ->assertSee('orcamento.pdf')
            ->assertSee('Segue o orçamento');

        $message = $this->conversation->messages()->latest('id')->first();
        $this->assertSame(MessageDirection::Outbound, $message->direction);
        $this->assertSame('document', $message->type);
        $this->assertSame(MessageStatus::Sent, $message->status);
        $this->assertSame('wamid.FILE1', $message->wa_message_id);
        Storage::disk('local')->assertExists($message->media_path);

        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/messages')
            && $request['type'] === 'document'
            && $request['document'] === ['id' => 'UPLOADED1', 'caption' => 'Segue o orçamento', 'filename' => 'orcamento.pdf']);
    }

    public function test_photo_is_sent_as_image(): void
    {
        Http::fake([
            'graph.facebook.com/*/media' => Http::response(['id' => 'UPLOADED2']),
            'graph.facebook.com/*/messages' => Http::response(['messages' => [['id' => 'wamid.FILE2']]]),
        ]);

        Livewire::test('pages::messages', ['conversation' => $this->conversation->id])
            ->set('attachment', UploadedFile::fake()->image('ar-condicionado.jpg'))
            ->call('send')
            ->assertHasNoErrors();

        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/messages')
            && $request['type'] === 'image'
            && $request['image'] === ['id' => 'UPLOADED2']);
    }

    public function test_photo_larger_than_the_whatsapp_limit_is_refused(): void
    {
        Http::preventStrayRequests();

        Livewire::test('pages::messages', ['conversation' => $this->conversation->id])
            ->set('attachment', UploadedFile::fake()->create('grande.jpg', 6 * 1024, 'image/jpeg'))
            ->assertHasErrors('attachment')
            ->assertSee('Fotos podem ter até 5 MB no WhatsApp.');
    }

    public function test_failed_file_can_be_retried(): void
    {
        Http::fakeSequence('graph.facebook.com/*')
            ->push(['error' => ['message' => 'Upload failed', 'code' => 131053]], 400)
            ->push(['id' => 'UPLOADED3'])
            ->push(['messages' => [['id' => 'wamid.FILE3']]]);

        $component = Livewire::test('pages::messages', ['conversation' => $this->conversation->id])
            ->set('attachment', UploadedFile::fake()->create('foto.pdf', 10, 'application/pdf'))
            ->call('send')
            ->assertSee('Tentar de novo');

        $component->call('retry', 1)->assertSet('notice', null);

        $message = $this->conversation->messages()->latest('id')->first();
        $this->assertSame(MessageStatus::Sent, $message->status);
        $this->assertSame('wamid.FILE3', $message->wa_message_id);
    }

    private function fakeMetaMedia(string $mimeType, string $content): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response(['url' => 'https://lookaside.fbsbx.com/whatsapp_business/attachments/?mid=1', 'mime_type' => $mimeType, 'file_size' => strlen($content)]),
            'lookaside.fbsbx.com/*' => Http::response($content, 200, ['Content-Type' => $mimeType]),
        ]);
    }

    /**
     * @param  array<string, string>  $media
     */
    private function receivedMedia(string $type, array $media): Message
    {
        return Message::factory()->for($this->conversation)->create([
            'type' => $type,
            'body' => null,
            'payload' => ['type' => $type, $type => $media],
        ]);
    }
}
