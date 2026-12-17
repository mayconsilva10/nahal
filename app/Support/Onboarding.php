<?php

namespace App\Support;

/**
 * Textos fixos das telas de entrada (boas-vindas e cadastro).
 */
class Onboarding
{
    /**
     * Destaques mostrados na tela de boas-vindas.
     *
     * @return list<array{icon: string, title: string, description: string}>
     */
    public static function highlights(): array
    {
        return [
            ['icon' => 'whatsapp', 'title' => __('Atenda seus clientes no WhatsApp'), 'description' => __('O assistente sugere respostas e você aprova.')],
            ['icon' => 'microphone', 'title' => __('Ensine seu negócio por áudio'), 'description' => __('Fale do seu jeito. Sem formulário comprido.')],
            ['icon' => 'cube', 'title' => __('Cadastre produtos e serviços'), 'description' => __('Preços, duração e condições num só lugar.')],
            ['icon' => 'calendar', 'title' => __('Organize sua agenda'), 'description' => __('Veja o que tem para hoje e para a semana.')],
            ['icon' => 'document', 'title' => __('Crie orçamentos'), 'description' => __('Monte e envie pelo WhatsApp em poucos toques.')],
            ['icon' => 'clipboard-check', 'title' => __('Acompanhe seus serviços'), 'description' => __('Do agendamento até a conclusão.')],
        ];
    }

    /**
     * Frases do carrossel da tela de boas-vindas.
     *
     * @return list<array{title: string, description: string}>
     */
    public static function slides(): array
    {
        return [
            ['title' => __('Seu trabalho organizado. Sem complicação.'), 'description' => __('Seu negócio começa no WhatsApp. Sua gestão acontece no ServiceFlow.')],
            ['title' => __('Responda clientes mais rápido.'), 'description' => __('O assistente lê as conversas e sugere a resposta. Você decide o que enviar.')],
            ['title' => __('Fale em vez de digitar.'), 'description' => __('Conte como você trabalha por áudio e o ServiceFlow aprende com você.')],
        ];
    }

    /**
     * Passos do cadastro: número => título curto.
     *
     * @return array<int, string>
     */
    public static function registrationSteps(): array
    {
        return [
            1 => __('Seus dados'),
            2 => __('Senha'),
            3 => __('Seu negócio'),
            4 => __('Onde você atende'),
        ];
    }
}
