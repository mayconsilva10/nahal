<?php

namespace App\Support\Ai;

use App\Models\Organization;
use App\Support\Live\CurrentOrganization;
use App\Support\Localization;
use Closure;

/**
 * Organização para quem a IA está trabalhando: define o idioma das respostas e a quem o uso é cobrado.
 *
 * Nas telas vale a organização atual (a de quem está logado). Fora delas (filas, webhook), quem chama a IA
 * informa a organização com `for()`, porque ali não há usuário logado.
 */
class AiContext
{
    /**
     * Como cada idioma é pedido à IA (as instruções são escritas em português).
     */
    private const LANGUAGE_NAMES = [
        'pt_BR' => 'português do Brasil',
        'es' => 'espanhol neutro (entendido no México, na Colômbia e na Espanha), tratando a pessoa por "tú"',
    ];

    private ?Organization $organization = null;

    public function __construct(private CurrentOrganization $current) {}

    /**
     * Executa o callback com a IA trabalhando para a organização informada.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $callback
     * @return TResult
     */
    public function for(Organization $organization, Closure $callback): mixed
    {
        $previous = $this->organization;
        $this->organization = $organization;

        try {
            return $callback();
        } finally {
            $this->organization = $previous;
        }
    }

    /**
     * Organização informada com `for()`, sem cair na organização atual.
     */
    public function explicitOrganization(): ?Organization
    {
        return $this->organization;
    }

    public function organization(): ?Organization
    {
        return $this->organization ?? $this->current->get() ?? $this->current->ofSignedInUser();
    }

    /**
     * Idioma em que a IA responde: o do assistente da organização.
     */
    public function locale(): string
    {
        return Localization::assistantLocale();
    }

    public function languageName(): string
    {
        return self::LANGUAGE_NAMES[$this->locale()] ?? self::LANGUAGE_NAMES[Localization::defaultLocale()];
    }

    /**
     * Nome do país da organização (em português, como as instruções), ou null sem organização.
     */
    public function countryName(): ?string
    {
        $country = $this->organization()?->country;

        return Localization::countries()[$country]['name'] ?? null;
    }

    /**
     * Regra de idioma (e país do negócio) acrescentada a todas as instruções enviadas à IA.
     */
    public function languageInstruction(): string
    {
        $country = $this->countryName();
        $where = $country !== null ? "O negócio fica em {$country}; use o vocabulário de lá. " : '';

        return $where."Escreva tudo o que for texto livre em {$this->languageName()}, com acentuação e ortografia corretas, "
            .'mesmo que estas instruções estejam em português. Valores fixos pedidos no formato (ids, chaves e opções de listas) não mudam.';
    }
}
