{{-- Selo de situação. Informe "tone" ou deixe que seja deduzido do texto (status). --}}
@props(['tone' => null, 'icon' => null])

@php
    $text = trim((string) $slot);

    $toneByStatus = [
        'success' => ['Ativo', 'Aprovado', 'Concluído', 'Cliente ativo', 'Confirmado', 'Respondida'],
        'warning' => ['Aguardando', 'Aguardando execução', 'Aguardando resposta', 'Em negociação', 'Pendente', 'Precisa de atenção'],
        'info' => ['Enviado', 'Agendado', 'Em andamento', 'Novo', 'Novo contato'],
        'danger' => ['Recusado', 'Cancelado', 'Expirado'],
    ];

    if ($tone === null) {
        $tone = 'neutral';

        foreach ($toneByStatus as $candidate => $statuses) {
            if (in_array($text, $statuses, true) || in_array($text, array_map(fn (string $status): string => __($status), $statuses), true)) {
                $tone = $candidate;
                break;
            }
        }
    }

    $tones = [
        'neutral' => 'bg-brand-soft text-brand',
        'brand' => 'bg-brand text-white',
        'success' => 'bg-success-soft text-success',
        'warning' => 'bg-warning-soft text-warning-strong',
        'danger' => 'bg-danger-soft text-danger',
        'info' => 'bg-info-soft text-info',
    ];
@endphp

<span {{ $attributes->class(['inline-flex items-center gap-1 whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-semibold', $tones[$tone] ?? $tones['neutral']]) }} data-tone="{{ $tone }}">
    @if ($icon)<x-icon :name="$icon" class="size-3.5" />@endif
    {{ $slot }}
</span>
