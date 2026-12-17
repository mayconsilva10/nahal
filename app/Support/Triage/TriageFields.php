<?php

namespace App\Support\Triage;

use App\Enums\TriageFieldType;
use Illuminate\Support\Str;

/**
 * Perguntas de um roteiro da ficha de triagem: {key, label, type, required, options}.
 */
class TriageFields
{
    public const MAX_FIELDS = 15;

    /**
     * Limpa as perguntas (vindas do formulário, de um modelo ou da IA) e dá a cada uma uma chave única.
     *
     * @param  iterable<mixed>  $fields
     * @return list<array{key: string, label: string, type: string, required: bool, options: list<string>}>
     */
    public static function clean(iterable $fields): array
    {
        $clean = [];
        $keys = [];

        foreach ($fields as $field) {
            if (! is_array($field)) {
                continue;
            }

            $label = Str::limit(trim((string) ($field['label'] ?? '')), 80, '');

            if ($label === '' || count($clean) >= self::MAX_FIELDS) {
                continue;
            }

            $type = TriageFieldType::tryFrom((string) ($field['type'] ?? '')) ?? TriageFieldType::Text;
            $options = $type === TriageFieldType::Choice ? self::options($field['options'] ?? []) : [];

            if ($type === TriageFieldType::Choice && $options === []) {
                $type = TriageFieldType::Text;
            }

            $key = self::uniqueKey((string) ($field['key'] ?? '') ?: $label, $keys);
            $keys[] = $key;

            $clean[] = [
                'key' => $key,
                'label' => $label,
                'type' => $type->value,
                'required' => (bool) ($field['required'] ?? true),
                'options' => $options,
            ];
        }

        return $clean;
    }

    /**
     * Opções a partir de uma lista ou de um texto separado por vírgulas.
     *
     * @return list<string>
     */
    public static function options(mixed $options): array
    {
        $list = is_array($options) ? $options : explode(',', (string) $options);

        return collect($list)
            ->map(fn (mixed $option): string => Str::limit(trim((string) $option), 40, ''))
            ->filter()
            ->unique()
            ->take(8)
            ->values()
            ->all();
    }

    /**
     * Campo que guarda o nome do cliente (o primeiro cujo rótulo fala em nome), para salvar o contato.
     *
     * @param  list<array<string, mixed>>  $fields
     */
    public static function nameKey(array $fields): ?string
    {
        foreach ($fields as $field) {
            $label = mb_strtolower((string) $field['label']);

            if (($field['type'] ?? '') === TriageFieldType::Text->value && (str_contains($label, 'nome') || str_contains($label, 'nombre'))
                && ! str_contains($label, 'empresa')) {
                return $field['key'];
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $taken
     */
    private static function uniqueKey(string $source, array $taken): string
    {
        $base = Str::limit(Str::slug($source, '_'), 40, '') ?: 'campo';
        $key = $base;
        $suffix = 2;

        while (in_array($key, $taken, true)) {
            $key = $base.'_'.$suffix++;
        }

        return $key;
    }
}
