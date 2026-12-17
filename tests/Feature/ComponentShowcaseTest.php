<?php

namespace Tests\Feature;

use Livewire\Livewire;
use Tests\TestCase;

class ComponentShowcaseTest extends TestCase
{
    public function test_showcase_page_displays_all_components(): void
    {
        $this->get('/ui')
            ->assertOk()
            ->assertSee('Componentes')
            ->assertSee('Primário')
            ->assertSee('Enviar pelo WhatsApp')
            ->assertSee('Rascunho')
            ->assertSee('Nome do serviço')
            ->assertSee('Tipo de preço')
            ->assertSee('Toque para falar')
            ->assertSee('Serviços')
            ->assertSee('Carlos Souza')
            ->assertSee('Remover este item?')
            ->assertSee('Nenhum compromisso hoje')
            ->assertSee('R$ 2.450,00')
            ->assertSee('data-icon="microphone"', false)
            ->assertSee('aria-label="Voltar"', false);
    }

    public function test_tabs_switch_selection(): void
    {
        Livewire::test('pages::ui')
            ->assertSet('tab', 'servicos')
            ->call('selectTab', 'produtos')
            ->assertSet('tab', 'produtos')
            ->call('selectTab', 'invalida')
            ->assertSet('tab', 'servicos');
    }

    public function test_mic_button_cycles_through_states(): void
    {
        Livewire::test('pages::ui')
            ->assertSee('Toque para falar')
            ->call('toggleMic')
            ->assertSet('micState', 'recording')
            ->assertSee('Ouvindo... toque para parar')
            ->call('toggleMic')
            ->assertSet('micState', 'processing')
            ->assertSee('Entendendo o que você disse...')
            ->call('toggleMic')
            ->assertSet('micState', 'idle');
    }

    public function test_form_shows_validation_errors_in_portuguese(): void
    {
        Livewire::test('pages::ui')
            ->call('save')
            ->assertHasErrors(['serviceName' => 'required', 'priceType' => 'required'])
            ->assertSee('Preencha nome do serviço.')
            ->assertSee('aria-invalid="true"', false);
    }

    public function test_form_saves_valid_data(): void
    {
        Livewire::test('pages::ui')
            ->set('serviceName', 'Instalação de ar-condicionado')
            ->set('priceType', 'a_partir_de')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Serviço "Instalação de ar-condicionado" salvo.')
            ->assertSet('serviceName', '');
    }

    public function test_confirmation_modal_runs_action(): void
    {
        Livewire::test('pages::ui')
            ->assertSee('wire:click="removeItem"', false)
            ->call('removeItem')
            ->assertSee('Item removido.');
    }
}
