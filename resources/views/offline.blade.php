{{-- Página mostrada quando o aparelho está sem conexão (guardada pelo service worker). --}}
<x-layouts::guest title="Sem conexão">
    <div class="flex flex-1 flex-col justify-center">
        <x-empty-state
            icon="wifi-off"
            :title="__('Você está sem internet')"
            :description="__('Não conseguimos carregar esta tela agora. Assim que a conexão voltar, é só tentar de novo.')"
        >
            <x-button type="button" icon="arrow-right" onclick="window.location.reload()">{{ __('Tentar de novo') }}</x-button>
            <p class="text-xs text-muted">{{ __('Suas mensagens e orçamentos continuam guardados no servidor.') }}</p>
        </x-empty-state>
    </div>
</x-layouts::guest>
