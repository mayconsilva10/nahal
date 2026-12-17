<?php

namespace App\Enums;

use App\Support\IdDocument;

/**
 * Tipo de cada pergunta da ficha de triagem. O tipo define como a resposta do cliente é conferida e guardada.
 * O valor "cpf" é o documento de identidade do país da organização (CPF, CURP, cédula, DNI/NIE).
 */
enum TriageFieldType: string
{
    case Text = 'texto';
    case Cpf = 'cpf';
    case Date = 'data';
    case YesNo = 'sim_nao';
    case Number = 'numero';
    case Address = 'endereco';
    case Choice = 'opcoes';
    case Photo = 'foto';

    public function label(): string
    {
        return match ($this) {
            self::Text => __('Texto'),
            self::Cpf => IdDocument::label(),
            self::Date => __('Data'),
            self::YesNo => __('Sim ou não'),
            self::Number => __('Número'),
            self::Address => __('Endereço'),
            self::Choice => __('Escolher entre opções'),
            self::Photo => __('Foto'),
        };
    }

    /**
     * Tipos com rótulo, para o formulário.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
