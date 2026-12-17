<?php

namespace App\Support\Triage;

use App\Enums\TriageDecision;
use App\Enums\TriageFieldType;
use App\Enums\TriageStatus;
use App\Support\IdDocument;
use App\Support\Localization;

/**
 * Ficha de triagem pronta para a tela: situação, selo e cada pergunta com a resposta (documento de identidade mascarado) ou o que falta.
 */
class TriageCard
{
    /**
     * @param  array{script_name: string, fields: list<array<string, mixed>>, answers: array<string, array{value: string, valid: bool}>, status: string, summary: ?string, decision: ?string}|null  $triage
     * @return array{script_name: string, status: string, status_label: string, tone: string, summary: ?string, decision: ?string, decision_label: ?string, pending: bool, ready: bool, missing: int, rows: list<array{label: string, value: ?string, full_value: ?string, missing: bool, invalid: bool, required: bool, sensitive: bool}>}|null
     */
    public static function present(?array $triage): ?array
    {
        if ($triage === null) {
            return null;
        }

        $status = TriageStatus::tryFrom($triage['status']) ?? TriageStatus::Collecting;
        $decision = TriageDecision::tryFrom((string) $triage['decision']);
        $rows = [];
        $missing = 0;

        foreach ($triage['fields'] as $field) {
            $answer = $triage['answers'][$field['key']] ?? null;
            $isCpf = $field['type'] === TriageFieldType::Cpf->value;
            $invalid = $answer !== null && ! $answer['valid'];
            $isMissing = $answer === null || $invalid;

            if ($isMissing && $field['required']) {
                $missing++;
            }

            $rows[] = [
                'label' => $field['label'],
                'value' => $answer === null ? null : ($isCpf && ! $invalid ? IdDocument::mask($answer['value']) : __($answer['value'])),
                'full_value' => $answer['value'] ?? null,
                'missing' => $answer === null,
                'invalid' => $invalid,
                'required' => (bool) $field['required'],
                'sensitive' => $isCpf && ! $invalid,
            ];
        }

        return [
            'script_name' => $triage['script_name'],
            'status' => $status->value,
            'status_label' => $status->label(),
            'tone' => $status->tone(),
            'summary' => $triage['summary'],
            'decision' => $decision?->value,
            'decision_label' => $decision?->label(),
            'pending' => $decision === null,
            'ready' => $decision === null && $status === TriageStatus::Ready,
            'missing' => $missing,
            'rows' => $rows,
        ];
    }

    /**
     * A ficha está pronta e o prestador ainda não decidiu (filtro "Fichas prontas").
     *
     * @param  array<string, mixed>|null  $triage
     */
    public static function awaitsDecision(?array $triage): bool
    {
        return $triage !== null && $triage['decision'] === null && $triage['status'] === TriageStatus::Ready->value;
    }

    /**
     * Nome do cliente informado na ficha, quando houver.
     *
     * @param  array<string, mixed>|null  $triage
     */
    public static function clientName(?array $triage): ?string
    {
        $key = $triage !== null ? TriageFields::nameKey($triage['fields']) : null;
        $answer = $key !== null ? ($triage['answers'][$key] ?? null) : null;

        return $answer !== null && $answer['valid'] ? $answer['value'] : null;
    }

    /**
     * Situação calculada no servidor: "Fora" vem da IA; "Pronto" só com todas as perguntas obrigatórias respondidas e válidas.
     *
     * @param  list<array<string, mixed>>  $fields
     * @param  array<string, array{value: string, valid: bool}>  $answers
     */
    public static function statusFor(array $fields, array $answers, ?string $suggested): TriageStatus
    {
        if ($suggested === TriageStatus::OutOfScope->value) {
            return TriageStatus::OutOfScope;
        }

        foreach ($fields as $field) {
            if ($field['required'] && ! ($answers[$field['key']]['valid'] ?? false)) {
                return TriageStatus::Collecting;
            }
        }

        return TriageStatus::Ready;
    }

    /**
     * Mensagem educada (que o profissional revisa antes de enviar) para quem ele não vai atender, no idioma da tela.
     */
    public static function declineMessage(string $contactName): string
    {
        $locale = Localization::assistantLocale();
        $firstName = trim(explode(' ', trim($contactName))[0] ?? '');
        $greeting = $firstName !== '' && preg_match('/^\+?\d/', $firstName) !== 1 ? __('Olá, :name!', ['name' => $firstName], $locale) : __('Olá!', [], $locale);

        return $greeting.' '.__('Obrigado por nos procurar e por passar as informações. Analisamos o seu pedido e, neste momento, não vamos conseguir te atender. Desejamos que dê tudo certo!', [], $locale);
    }
}
