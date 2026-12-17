{{-- Selo "Anotado pelo assistente" com a frase do cliente de onde veio o dado. Espera $mark = {evidence, at} ou nulo. --}}
@if (! empty($mark))
    <p class="mt-1 flex items-start gap-1 text-xs text-info" data-anotado-assistente>
        <x-icon name="sparkles" class="mt-px size-3.5 shrink-0" />
        <span>
            {{ __('Anotado pelo assistente') }}
            @if (filled($mark['evidence'] ?? null))
                · <span class="text-muted">{{ __('o cliente disse') }} “{{ $mark['evidence'] }}”</span>
            @endif
        </span>
    </p>
@endif
