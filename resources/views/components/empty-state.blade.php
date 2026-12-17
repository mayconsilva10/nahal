{{-- Estado vazio que explica o próximo passo. O slot recebe a ação principal. --}}
@props(['icon' => 'inbox', 'title', 'description' => null])

<div {{ $attributes->class('flex flex-col items-center gap-3 rounded-card border border-dashed border-line bg-surface px-6 py-10 text-center') }}>
    <span class="grid size-14 place-items-center rounded-full bg-brand-soft text-brand">
        <x-icon :name="$icon" class="size-7" />
    </span>
    <h2 class="text-base font-semibold text-ink">{{ $title }}</h2>
    @if ($description)
        <p class="max-w-sm text-sm text-muted">{{ $description }}</p>
    @endif
    @if ($slot->isNotEmpty())
        <div class="mt-2 flex flex-col items-center gap-2">{{ $slot }}</div>
    @endif
</div>
