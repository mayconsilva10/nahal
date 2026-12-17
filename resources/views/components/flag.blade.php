{{-- Bandeira simplificada de um país atendido (código ISO de 2 letras). Decorativa: o nome do país vem ao lado. --}}
@props(['country'])

<svg viewBox="0 0 30 20" aria-hidden="true" {{ $attributes->class('shrink-0 overflow-hidden rounded-sm ring-1 ring-line') }}>
    @switch($country)
        @case('BR')
            <rect width="30" height="20" fill="#009C3B" />
            <polygon points="15,2.5 27,10 15,17.5 3,10" fill="#FFDF00" />
            <circle cx="15" cy="10" r="4.6" fill="#002776" />
            @break
        @case('MX')
            <rect width="10" height="20" fill="#006847" />
            <rect x="10" width="10" height="20" fill="#FFFFFF" />
            <rect x="20" width="10" height="20" fill="#CE1126" />
            <circle cx="15" cy="10" r="2.4" fill="#8C5A2B" />
            @break
        @case('CO')
            <rect width="30" height="10" fill="#FCD116" />
            <rect y="10" width="30" height="5" fill="#003893" />
            <rect y="15" width="30" height="5" fill="#CE1126" />
            @break
        @case('ES')
            <rect width="30" height="20" fill="#AA151B" />
            <rect y="5" width="30" height="10" fill="#F1BF00" />
            @break
        @default
            <rect width="30" height="20" fill="#E5E7EB" />
    @endswitch
</svg>
