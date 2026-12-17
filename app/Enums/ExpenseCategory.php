<?php

namespace App\Enums;

/**
 * Tipo do gasto anotado pelo prestador. O valor guardado fica em português; a tela mostra o rótulo traduzido.
 */
enum ExpenseCategory: string
{
    case Material = 'Material';
    case Fuel = 'Combustível';
    case Tool = 'Ferramenta';
    case Food = 'Alimentação';
    case Other = 'Outro';

    /**
     * Rótulo no idioma da tela.
     */
    public function label(): string
    {
        return __($this->value);
    }

    /**
     * Opções para os campos de escolha (valor => rótulo traduzido).
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $category): array => [$category->value => $category->label()])->all();
    }

    /**
     * Ícone usado nas listas e no formulário.
     */
    public function icon(): string
    {
        return match ($this) {
            self::Material => 'cube',
            self::Fuel => 'truck',
            self::Tool => 'wrench',
            self::Food => 'shopping-bag',
            self::Other => 'tag',
        };
    }
}
