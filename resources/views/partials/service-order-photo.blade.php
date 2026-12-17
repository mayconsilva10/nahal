{{--
    Ilustração no lugar da foto de evidência (fase de interface: nenhuma imagem é guardada).
    Recebe $kind: condensadora, evaporadora, ferramentas ou upload.
--}}
@switch($kind)
    @case('condensadora')
        <svg viewBox="0 0 120 90" class="size-full" aria-hidden="true">
            <rect width="120" height="90" fill="#DDE3E8" />
            <rect y="62" width="120" height="28" fill="#C9D1D8" />
            <rect x="22" y="20" width="76" height="50" rx="4" fill="#F7F8F9" stroke="#AEB6BF" stroke-width="2" />
            <circle cx="50" cy="45" r="17" fill="#E5E9ED" stroke="#8C959F" stroke-width="2" />
            <path d="M50 30v30M35 45h30M39.5 34.5l21 21M60.5 34.5l-21 21" stroke="#8C959F" stroke-width="2" />
            <rect x="74" y="28" width="16" height="34" rx="2" fill="#E5E9ED" />
            <path d="M76 33h12M76 38h12M76 43h12M76 48h12M76 53h12" stroke="#AEB6BF" stroke-width="1.5" />
            <path d="M22 72h76" stroke="#737B85" stroke-width="3" />
        </svg>
        @break
    @case('evaporadora')
        <svg viewBox="0 0 120 90" class="size-full" aria-hidden="true">
            <rect width="120" height="90" fill="#EEF1F3" />
            <rect x="14" y="24" width="92" height="30" rx="8" fill="#FFFFFF" stroke="#C3CAD1" stroke-width="2" />
            <path d="M22 46h76" stroke="#AEB6BF" stroke-width="2" stroke-linecap="round" />
            <circle cx="96" cy="32" r="2" fill="#16865C" />
            <path d="M40 62c0 5-3 5-3 10M60 62c0 5-3 5-3 10M80 62c0 5-3 5-3 10" stroke="#9DB7C9" stroke-width="2" stroke-linecap="round" fill="none" />
        </svg>
        @break
    @case('ferramentas')
        <svg viewBox="0 0 120 90" class="size-full" aria-hidden="true">
            <rect width="120" height="90" fill="#E8E4DC" />
            <rect x="28" y="28" width="26" height="40" rx="6" fill="#F5F6F7" stroke="#8C959F" stroke-width="2" />
            <path d="M36 28v-6M46 28v-6" stroke="#737B85" stroke-width="3" stroke-linecap="round" />
            <path d="M68 66l24-24m-4-8a8 8 0 1 0 8 8l-5 1-4-4 1-5Z" stroke="#292D32" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" fill="none" />
        </svg>
        @break
    @default
        <span class="grid size-full place-items-center bg-brand-soft text-brand">
            <x-icon name="camera" class="size-8" />
        </span>
@endswitch
