{{-- Título de seção da landing: selo pequeno, título (h2 com id para aria-labelledby) e frase de apoio. --}}
<div @class(['flex max-w-2xl flex-col gap-3', 'mx-auto text-center' => $center ?? true])>
    @if (filled($eyebrow ?? null))
        <p class="text-sm font-semibold text-success">{{ $eyebrow }}</p>
    @endif
    <h2 id="{{ $id }}" class="text-3xl font-bold tracking-tight text-ink text-balance lg:text-4xl">{{ $heading }}</h2>
    @if (filled($lead ?? null))
        <p class="text-lg text-muted text-pretty">{{ $lead }}</p>
    @endif
</div>
