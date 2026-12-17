<?php

use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Ajuda e suporte (§7.9): dúvidas comuns em linguagem simples, cada uma com o atalho para resolver.
 */
new #[Title('Ajuda e suporte')] class extends Component
{
    /**
     * @return list<array{question: string, answer: string, link: ?array{label: string, href: string}}>
     */
    #[Computed]
    public function questions(): array
    {
        return [
            [
                'question' => __('Como eu ensino o meu negócio ao assistente?'),
                'answer' => __('Toque em “Ensinar algo novo” e fale do seu jeito, como se explicasse para um amigo. Ele mostra o que entendeu e só guarda quando você confirma.'),
                'link' => ['label' => __('Ensinar o assistente'), 'href' => route('conhecimento')],
            ],
            [
                'question' => __('Como vejo o que ele vai responder aos clientes?'),
                'answer' => __('Use “Testar como ele responde”: você finge ser um cliente e vê a resposta. Se não gostar, toque em “Não é assim que eu responderia” e explique.'),
                'link' => ['label' => __('Testar o assistente'), 'href' => route('conhecimento')],
            ],
            [
                'question' => __('Ele pode inventar um preço ou um horário?'),
                'answer' => __('Não. Ele só usa o que você ensinou e cadastrou. Se não souber, avisa o cliente que vai confirmar com você.'),
                'link' => null,
            ],
            [
                'question' => __('O que acontece quando ele não sabe responder?'),
                'answer' => __('Ele manda uma mensagem de espera para o cliente e a conversa aparece em Mensagens marcada como “Precisa de você”.'),
                'link' => ['label' => __('Abrir Mensagens'), 'href' => route('mensagens.index')],
            ],
            [
                'question' => __('Ele pode dar desconto ou marcar horário sozinho?'),
                'answer' => __('Não. Desconto, horário marcado, prazos e dinheiro são sempre com você.'),
                'link' => ['label' => __('Ver o que ele pode fazer'), 'href' => route('mais.assistente')],
            ],
            [
                'question' => __('Ele responde sozinho ou eu preciso enviar?'),
                'answer' => __('Você escolhe. No começo, ele escreve e você envia. Quando confiar, pode deixar ele responder sozinho o que já sabe.'),
                'link' => ['label' => __('Escolher'), 'href' => route('mais.assistente')],
            ],
            [
                'question' => __('Como conecto o WhatsApp do meu negócio?'),
                'answer' => __('Em “Conexão do WhatsApp”, siga os passos. Use o número que seus clientes já conhecem.'),
                'link' => ['label' => __('Conectar o WhatsApp'), 'href' => route('whatsapp.conexao')],
            ],
            [
                'question' => __('Como faço um orçamento?'),
                'answer' => __('Em Orçamentos, toque em “Novo orçamento”, escolha o cliente e os serviços. O total é calculado sozinho e você envia pelo WhatsApp.'),
                'link' => ['label' => __('Fazer um orçamento'), 'href' => route('orcamentos.create')],
            ],
            [
                'question' => __('O cliente me pagou. Onde eu anoto?'),
                'answer' => __('Abra o serviço em Ordens de serviço e toque em “Registrar pagamento”. Se ele pagou só uma parte, anote o que recebeu e depois anote o resto.'),
                'link' => ['label' => __('Ver meus serviços'), 'href' => route('ordens-de-servico.index')],
            ],
            [
                'question' => __('Como anoto um gasto, como gasolina ou material?'),
                'answer' => __('Em Financeiro, toque em “Anotar gasto”. Diga o que foi, quanto custou e pronto.'),
                'link' => ['label' => __('Anotar um gasto'), 'href' => route('financeiro.gastos.create')],
            ],
            [
                'question' => __('Como sei quem ainda me deve?'),
                'answer' => __('Em Financeiro, veja “Falta receber”. Aparecem os serviços já feitos que o cliente ainda não pagou.'),
                'link' => ['label' => __('Abrir Financeiro'), 'href' => route('financeiro.index')],
            ],
        ];
    }
};
?>

<div class="mx-auto w-full max-w-2xl pb-8">
    <x-page-header :title="__('Ajuda e suporte')" :subtitle="__('Toque numa dúvida para ver a resposta')" :back="route('mais')" />

    <x-card :padding="false" class="divide-y divide-line">
        @foreach ($this->questions as $item)
            <details class="group" wire:key="duvida-{{ $loop->index }}">
                <summary class="flex min-h-14 cursor-pointer list-none items-center gap-3 p-4 font-semibold text-ink hover:bg-background [&::-webkit-details-marker]:hidden">
                    <x-icon name="question" class="size-5 shrink-0 text-muted" />
                    <span class="flex-1">{{ $item['question'] }}</span>
                    <x-icon name="chevron-down" class="size-5 shrink-0 text-muted transition-transform group-open:rotate-180" />
                </summary>
                <div class="px-4 pb-4 pl-12 text-sm text-ink">
                    <p>{{ $item['answer'] }}</p>
                    @if ($item['link'])
                        <a href="{{ $item['link']['href'] }}" class="mt-2 inline-flex min-h-11 items-center gap-1 font-semibold text-brand underline">
                            {{ $item['link']['label'] }}
                            <x-icon name="arrow-right" class="size-4" />
                        </a>
                    @endif
                </div>
            </details>
        @endforeach
    </x-card>

    <x-card class="mt-6 flex items-start gap-3 bg-brand-soft">
        <x-icon name="chat" class="size-5 shrink-0 text-brand" />
        <div class="text-sm text-ink">
            <p class="font-semibold">{{ __('Ainda com dúvida?') }}</p>
            <p class="mt-1">{{ __('Em breve você vai poder falar com a nossa equipe direto por aqui.') }}</p>
        </div>
    </x-card>
</div>
