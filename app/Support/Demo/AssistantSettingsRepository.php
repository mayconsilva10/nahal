<?php

namespace App\Support\Demo;

/**
 * Permissões do assistente (§9.3): o que o prestador deixa o assistente fazer sozinho nas conversas.
 *
 * As permissões liberáveis começam ligadas, inclusive marcar horários na agenda (o prestador é avisado de cada
 * marcação e pode desfazer). O que só o prestador decide (desconto, prazo, regras e dinheiro) fica sempre com ele:
 * o assistente chama o prestador nesses casos.
 */
class AssistantSettingsRepository
{
    private const STORE_KEY = 'assistant_settings';

    /**
     * Permissões liberáveis: chave => rótulo, explicação ao prestador e como a regra é passada à IA.
     *
     * @var array<string, array{label: string, description: string, instruction: string}>
     */
    public const PERMISSIONS = [
        'greet' => [
            'label' => 'Cumprimentar os clientes',
            'description' => 'Dizer oi e se apresentar como seu assistente.',
            'instruction' => 'cumprimentar o cliente e se apresentar',
        ],
        'identify_service' => [
            'label' => 'Entender o que o cliente precisa',
            'description' => 'Descobrir qual serviço a pessoa está procurando.',
            'instruction' => 'identificar qual serviço o cliente procura',
        ],
        'ask_missing' => [
            'label' => 'Perguntar o que estiver faltando',
            'description' => 'Ex.: endereço, modelo do aparelho, melhor horário.',
            'instruction' => 'perguntar ao cliente os dados que faltam (endereço, modelo, melhor horário)',
        ],
        'inform_services' => [
            'label' => 'Contar quais serviços você faz',
            'description' => 'Só os serviços que você cadastrou ou me ensinou.',
            'instruction' => 'informar os serviços cadastrados',
        ],
        'inform_hours' => [
            'label' => 'Informar seus horários',
            'description' => 'Os dias e horários em que você trabalha.',
            'instruction' => 'informar os dias e horários de trabalho',
        ],
        'inform_prices' => [
            'label' => 'Informar seus preços',
            'description' => 'Só os preços que você cadastrou. Nunca inventa valor.',
            'instruction' => 'informar os preços cadastrados',
        ],
        'schedule' => [
            'label' => 'Marcar horários na sua agenda',
            'description' => 'Só nos horários livres do seu expediente. Você recebe um aviso de cada horário marcado e pode desfazer.',
            'instruction' => 'marcar, remarcar e desmarcar horários na agenda, só nos horários livres',
        ],
    ];

    /**
     * O que só o prestador decide (§9.3): sempre fica com ele.
     *
     * @var list<string>
     */
    public const ALWAYS_WITH_PROVIDER = [
        'Dar desconto',
        'Prometer prazo de entrega ou garantia',
        'Mudar suas regras e preços',
        'Mexer com dinheiro (cobrar, receber ou devolver)',
    ];

    public function __construct(protected DemoStore $store) {}

    /**
     * Situação de cada permissão liberável (true = o assistente pode).
     *
     * @return array<string, bool>
     */
    public function permissions(): array
    {
        return self::resolve($this->storedPermissions());
    }

    /**
     * Completa as permissões gravadas com o padrão (ligada) e descarta chaves desconhecidas.
     *
     * @param  array<string, mixed>  $stored
     * @return array<string, bool>
     */
    public static function resolve(array $stored): array
    {
        $permissions = [];

        foreach (array_keys(self::PERMISSIONS) as $key) {
            $permissions[$key] = (bool) ($stored[$key] ?? true);
        }

        return $permissions;
    }

    public function setPermission(string $key, bool $allowed): void
    {
        if (! array_key_exists($key, self::PERMISSIONS)) {
            return;
        }

        $this->storePermissions(array_merge($this->permissions(), [$key => $allowed]));
    }

    /**
     * @return array<string, mixed>
     */
    protected function storedPermissions(): array
    {
        return $this->store->value(self::STORE_KEY)['permissions'] ?? [];
    }

    /**
     * @param  array<string, bool>  $permissions
     */
    protected function storePermissions(array $permissions): void
    {
        $this->store->putValue(self::STORE_KEY, ['permissions' => $permissions]);
    }
}
