<?php

namespace App\Support;

use Illuminate\Support\Facades\Route;

/**
 * Áreas da navegação principal (barra inferior no celular e sidebar no desktop).
 */
class Navigation
{
    /**
     * @return list<array{key: string, label: string, short_label: string, route: string, active: string, icon: string, mobile: bool}>
     */
    public static function items(): array
    {
        return [
            ['key' => 'inicio', 'label' => __('Início'), 'short_label' => __('Início'), 'route' => 'inicio', 'active' => 'inicio', 'icon' => 'home', 'mobile' => true],
            ['key' => 'ensinar-ia', 'label' => __('Ensinar a IA'), 'short_label' => __('Ensinar a IA'), 'route' => 'conhecimento', 'active' => 'conhecimento', 'icon' => 'sparkles', 'mobile' => false],
            ['key' => 'mensagens', 'label' => __('Mensagens'), 'short_label' => __('Mensagens'), 'route' => 'mensagens.index', 'active' => 'mensagens.*', 'icon' => 'chat', 'mobile' => true],
            ['key' => 'clientes', 'label' => __('Clientes'), 'short_label' => __('Clientes'), 'route' => 'clientes.index', 'active' => 'clientes.*', 'icon' => 'users', 'mobile' => false],
            ['key' => 'servicos', 'label' => __('Produtos e Serviços'), 'short_label' => __('Serviços'), 'route' => 'servicos.index', 'active' => 'servicos.*', 'icon' => 'cube', 'mobile' => true],
            ['key' => 'orcamentos', 'label' => __('Orçamentos'), 'short_label' => __('Orçamentos'), 'route' => 'orcamentos.index', 'active' => 'orcamentos.*', 'icon' => 'document', 'mobile' => false],
            ['key' => 'agenda', 'label' => __('Agenda'), 'short_label' => __('Agenda'), 'route' => 'agenda.index', 'active' => 'agenda.*', 'icon' => 'calendar', 'mobile' => true],
            ['key' => 'ordens', 'label' => __('Ordens de serviço'), 'short_label' => __('Ordens'), 'route' => 'ordens-de-servico.index', 'active' => 'ordens-de-servico.*', 'icon' => 'clipboard-check', 'mobile' => false],
            ['key' => 'financeiro', 'label' => __('Financeiro'), 'short_label' => __('Financeiro'), 'route' => 'financeiro.index', 'active' => 'financeiro.*', 'icon' => 'banknotes', 'mobile' => false],
            ['key' => 'relatorios', 'label' => __('Relatórios'), 'short_label' => __('Relatórios'), 'route' => 'relatorios.index', 'active' => 'relatorios.*', 'icon' => 'chart-bar', 'mobile' => false],
            ['key' => 'plano', 'label' => __('Meu plano'), 'short_label' => __('Meu plano'), 'route' => 'meu-plano', 'active' => 'meu-plano', 'icon' => 'credit-card', 'mobile' => false],
            ['key' => 'mais', 'label' => __('Mais'), 'short_label' => __('Mais'), 'route' => 'mais', 'active' => 'mais*', 'icon' => 'grid', 'mobile' => true],
        ];
    }

    /**
     * Itens exibidos na barra inferior do celular.
     *
     * @return list<array{key: string, label: string, short_label: string, route: string, active: string, icon: string, mobile: bool}>
     */
    public static function mobileItems(): array
    {
        return array_values(array_filter(self::items(), fn (array $item): bool => $item['mobile']));
    }

    /**
     * Indica se o item corresponde à rota atual.
     *
     * @param  array{active: string}  $item
     */
    public static function isActive(array $item): bool
    {
        return Route::currentRouteNamed($item['active']);
    }
}
