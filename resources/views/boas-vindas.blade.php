{{-- Tela de boas-vindas: apresentação curta e as duas formas de entrar. --}}
@use('App\Support\Onboarding')

@php
    $slides = Onboarding::slides();
    $highlights = Onboarding::highlights();
@endphp

<x-layouts::guest title="Boas-vindas" :logo="false" wide>
    <div class="flex flex-1 flex-col gap-6 lg:grid lg:flex-none lg:grid-cols-2 lg:items-center lg:gap-14">
        {{-- Destaque com carrossel de frases --}}
        <section
            x-data="{ slide: 0, total: {{ count($slides) }}, timer: null }"
            x-init="timer = setInterval(() => slide = (slide + 1) % total, 6000)"
            @pointerdown="clearInterval(timer)"
            class="relative flex flex-1 flex-col overflow-hidden rounded-[1.75rem] bg-brand px-6 pt-8 pb-6 text-white shadow-float lg:min-h-[38rem] lg:flex-none lg:px-10 lg:pt-10"
            aria-roledescription="{{ __('carrossel') }}"
            aria-label="{{ __('Apresentação do ServiceFlow') }}"
        >
            {{-- Brilhos de fundo --}}
            <div class="pointer-events-none absolute -top-24 -right-24 size-72 rounded-full bg-white/5" aria-hidden="true"></div>
            <div class="pointer-events-none absolute -bottom-32 -left-20 size-80 rounded-full bg-white/5" aria-hidden="true"></div>

            <x-logo inverted class="relative [&_span]:text-2xl" />

            <div class="relative mt-8 min-h-36 lg:mt-12 lg:min-h-44" aria-live="polite">
                @foreach ($slides as $index => $slide)
                    <div x-show="slide === {{ $index }}" @if ($index > 0) x-cloak @endif
                        x-transition:enter="transition duration-300" x-transition:enter-start="opacity-0 translate-y-1">
                        <h1 class="text-[1.75rem] leading-tight font-bold tracking-tight lg:text-4xl">{{ $slide['title'] }}</h1>
                        <p class="mt-3 max-w-sm text-base text-white/75">{{ $slide['description'] }}</p>
                    </div>
                @endforeach
            </div>

            {{-- Ilustração: o dia do prestador (conversa, agenda e ferramenta) --}}
            <div class="relative mx-auto mt-auto w-full max-w-xs py-6 lg:max-w-sm" aria-hidden="true">
                <div class="rounded-card bg-white/10 p-4 backdrop-blur">
                    <div class="flex items-start gap-3">
                        <span class="grid size-10 shrink-0 place-items-center rounded-full bg-success text-white">
                            <x-icon name="whatsapp" class="size-5" />
                        </span>
                        <div class="rounded-2xl rounded-tl-sm bg-white px-3 py-2 text-sm text-ink">
                            {{ __('Vocês fazem instalação de ar-condicionado?') }}
                        </div>
                    </div>
                    <div class="mt-3 ml-auto flex w-fit items-center gap-2 rounded-2xl rounded-tr-sm bg-white/20 px-3 py-2 text-sm">
                        <x-icon name="sparkles" class="size-4" />
                        {{ __('Sugestão pronta para enviar') }}
                    </div>
                </div>
                <div class="-mt-3 ml-6 flex w-fit items-center gap-3 rounded-card bg-white px-4 py-3 text-ink shadow-float">
                    <span class="grid size-9 place-items-center rounded-control bg-brand-soft text-brand">
                        <x-icon name="calendar" class="size-5" />
                    </span>
                    <span class="text-sm">
                        <span class="block font-semibold">{{ __('Hoje, 08:00') }}</span>
                        <span class="text-muted">{{ __('Instalação agendada') }}</span>
                    </span>
                    <x-icon name="check-circle" class="size-5 text-success" />
                </div>
                <span class="absolute top-2 -right-1 grid size-12 rotate-12 place-items-center rounded-2xl bg-warning text-brand shadow-float">
                    <x-icon name="wrench" class="size-6" />
                </span>
            </div>

            <div class="relative flex justify-center gap-1" role="group" aria-label="{{ __('Escolher destaque') }}">
                @foreach ($slides as $index => $slide)
                    <button
                        type="button"
                        class="grid size-6 place-items-center"
                        @click="slide = {{ $index }}; clearInterval(timer)"
                        :aria-current="slide === {{ $index }} ? 'true' : 'false'"
                        aria-label="{{ __('Ver destaque :number de :total', ['number' => $index + 1, 'total' => count($slides)]) }}"
                    >
                        <span class="block h-2 rounded-full bg-white transition-all {{ $index === 0 ? 'w-5' : 'w-2 opacity-40' }}"
                            :class="{ 'w-5 opacity-100': slide === {{ $index }}, 'w-2 opacity-40': slide !== {{ $index }} }"></span>
                    </button>
                @endforeach
            </div>
        </section>

        {{-- Ações (e destaques no desktop) --}}
        <section class="flex flex-col gap-6">
            <div class="hidden lg:block">
                <h2 class="text-4xl leading-tight font-bold tracking-tight text-ink">{{ __('Seu assistente inteligente para prestadores de serviços.') }}</h2>
                <ul class="mt-8 grid grid-cols-2 gap-x-6 gap-y-5">
                    @foreach ($highlights as $highlight)
                        <li class="flex items-start gap-3">
                            <span class="grid size-10 shrink-0 place-items-center rounded-control bg-surface text-brand shadow-card">
                                <x-icon :name="$highlight['icon']" class="size-5" />
                            </span>
                            <span>
                                <span class="block text-sm font-semibold text-ink">{{ $highlight['title'] }}</span>
                                <span class="block text-sm text-muted">{{ $highlight['description'] }}</span>
                            </span>
                        </li>
                    @endforeach
                </ul>
            </div>

            <div class="flex flex-col gap-3 lg:max-w-sm">
                <x-button :href="route('cadastro')" size="lg" icon-right="arrow-right" block>{{ __('Começar agora') }}</x-button>
                <x-button :href="route('entrar')" variant="secondary" size="lg" block>{{ __('Já tenho uma conta') }}</x-button>
                <p class="text-center text-xs text-muted lg:text-left">{{ __('Criar a conta leva menos de 2 minutos.') }}</p>
            </div>
        </section>
    </div>
</x-layouts::guest>
