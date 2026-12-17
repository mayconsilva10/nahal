{{-- Faixa do assistente pausado (teste acabou, pagamento recusado ou plano encerrado): motivo e o botão "Pagar e reativar". --}}
@use('App\Enums\PlanPauseReason')
@use('App\Support\Billing\Plan')
@inject('currentOrganization', 'App\Support\Live\CurrentOrganization')

@php
    $pausedOrganization = $currentOrganization->ofSignedInUser();
    $pauseReason = $pausedOrganization?->planPauseReason();
@endphp

@if ($pauseReason !== null)
    <div class="border-b border-danger/20 bg-danger-soft text-danger" role="alert" data-plan-paused="{{ $pauseReason->value }}">
        <div class="mx-auto flex max-w-5xl flex-wrap items-center gap-3 px-4 py-3 sm:flex-nowrap lg:px-8">
            <span class="grid size-10 shrink-0 place-items-center rounded-full bg-surface">
                <x-icon name="pause" class="size-5" />
            </span>
            <div class="min-w-0 flex-1">
                <p class="font-semibold">
                    @switch($pauseReason)
                        @case(PlanPauseReason::TrialEnded)
                            {{ __('Seu teste grátis acabou. Seu assistente está pausado.') }}
                            @break
                        @case(PlanPauseReason::SubscriptionEnded)
                            {{ __('Seu plano foi encerrado. Seu assistente está pausado.') }}
                            @break
                        @case(PlanPauseReason::Admin)
                            {{ __('Nossa equipe pausou seu assistente.') }}
                            @break
                        @default
                            {{ __('Não conseguimos receber seu pagamento. Seu assistente está pausado.') }}
                    @endswitch
                </p>
                @if ($pauseReason === PlanPauseReason::Admin)
                    <p class="text-sm">{{ __('Fale com a gente em "Ajuda e suporte" para ele voltar. Seus dados estão guardados.') }}</p>
                @else
                    <p class="text-sm">{{ __('Pague :price/mês e ele volta a responder no WhatsApp na hora. Seus dados estão guardados.', ['price' => Plan::formattedPriceFor($pausedOrganization)]) }}</p>
                @endif
            </div>
            @if ($pauseReason !== PlanPauseReason::Admin)
                <form method="POST" action="{{ route('assinatura.iniciar') }}" class="w-full sm:w-auto" data-reactivate-form>
                    @csrf
                    <x-button type="submit" size="lg" variant="danger" icon="credit-card" block class="sm:w-auto">{{ __('Pagar e reativar') }}</x-button>
                </form>
            @endif
        </div>
    </div>
@endif
