<?php

namespace App\Support\Triage;

use App\Enums\TriageFieldType;
use App\Models\Conversation;
use App\Models\ConversationTriage;
use App\Models\TriageScript;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Grava na conversa a ficha de triagem que o assistente preencheu, conferindo cada resposta (CPF, datas...).
 * A situação final é decidida aqui, não pela IA: "Pronto" só com todas as perguntas obrigatórias respondidas e válidas.
 */
class TriageRecorder
{
    private const SUMMARY_LIMIT = 300;

    /**
     * Roteiros ligados da organização da conversa.
     *
     * @return Collection<int, TriageScript>
     */
    public function activeScripts(Conversation $conversation): Collection
    {
        return $conversation->organization->triageScripts()->where('active', true)->orderBy('name')->get();
    }

    /**
     * Junta o que a IA entendeu à ficha da conversa. Respostas já guardadas só mudam quando o cliente informa algo novo.
     *
     * @param  array{script?: mixed, answers?: mixed, status?: mixed, summary?: mixed}  $result
     * @param  Collection<int, TriageScript>  $scripts
     */
    public function record(Conversation $conversation, array $result, Collection $scripts): ?ConversationTriage
    {
        $triage = $conversation->triage;
        $script = $this->findScript($scripts, (string) ($result['script'] ?? ''))
            ?? ($triage?->triage_script_id !== null ? $scripts->firstWhere('id', $triage->triage_script_id) : null);

        if ($script === null && $triage === null) {
            return null;
        }

        $fields = $script !== null ? $script->fields : $triage->fields;
        $answers = collect($triage->answers ?? [])->only(array_column($fields, 'key'))->all();

        foreach (is_array($result['answers'] ?? null) ? $result['answers'] : [] as $answer) {
            $field = $this->findField($fields, (string) ($answer['field'] ?? ''));
            $normalized = $field !== null ? TriageAnswers::normalize($field, $answer['value'] ?? null, $conversation->organization->country) : null;

            if ($normalized !== null) {
                $answers[$field['key']] = $normalized;
            }
        }

        $summary = Str::limit(trim((string) ($result['summary'] ?? '')), self::SUMMARY_LIMIT);

        return $conversation->triage()->updateOrCreate([], [
            'triage_script_id' => $script?->id ?? $triage->triage_script_id,
            'script_name' => $script?->name ?? $triage->script_name,
            'fields' => $fields,
            'answers' => $answers,
            'status' => TriageCard::statusFor($fields, $answers, is_string($result['status'] ?? null) ? $result['status'] : null),
            'summary' => $summary !== '' ? $summary : $triage?->summary,
        ]);
    }

    /**
     * O cliente mandou uma foto e a ficha espera uma: guarda como recebida (a IA não vê a foto; o profissional vê na conversa).
     */
    public function keepPhoto(Conversation $conversation): bool
    {
        $triage = $conversation->triage;

        if ($triage === null) {
            return false;
        }

        $answers = $triage->answers ?? [];
        $photoField = collect($triage->fields)->first(
            fn (array $field): bool => $field['type'] === TriageFieldType::Photo->value && ! isset($answers[$field['key']])
        );

        if ($photoField === null) {
            return false;
        }

        $answers[$photoField['key']] = ['value' => TriageAnswers::PHOTO_RECEIVED, 'valid' => true];

        $triage->update([
            'answers' => $answers,
            'status' => TriageCard::statusFor($triage->fields, $answers, $triage->status->value),
        ]);

        return true;
    }

    /**
     * Ficha atual, para a IA saber o que já foi respondido e o que falta perguntar.
     */
    public function describe(Conversation $conversation): ?string
    {
        $triage = $conversation->triage;

        if ($triage === null) {
            return null;
        }

        $lines = ["## Ficha de triagem desta conversa (roteiro \"{$triage->script_name}\")"];
        $answers = $triage->answers ?? [];

        foreach ($triage->fields as $field) {
            $answer = $answers[$field['key']] ?? null;
            $value = match (true) {
                $answer === null => $field['required'] ? '(falta perguntar)' : '(opcional, ainda sem resposta)',
                ! $answer['valid'] => "{$answer['value']} (inválido: peça para o cliente conferir)",
                default => $answer['value'],
            };
            $lines[] = "- {$field['label']} [{$field['key']}]: {$value}";
        }

        return implode("\n", $lines);
    }

    /**
     * @param  Collection<int, TriageScript>  $scripts
     */
    private function findScript(Collection $scripts, string $name): ?TriageScript
    {
        $name = mb_strtolower(trim($name));

        return $name === '' ? null : $scripts->first(fn (TriageScript $script): bool => mb_strtolower(trim($script->name)) === $name);
    }

    /**
     * Campo pela chave ou, se a IA mandou o rótulo, pelo rótulo.
     *
     * @param  list<array<string, mixed>>  $fields
     * @return array<string, mixed>|null
     */
    private function findField(array $fields, string $reference): ?array
    {
        $reference = mb_strtolower(trim($reference));

        foreach ($fields as $field) {
            if ($field['key'] === $reference || mb_strtolower($field['label']) === $reference) {
                return $field;
            }
        }

        return null;
    }
}
