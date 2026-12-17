<?php

use App\Enums\PlanPauseReason;
use App\Enums\PlanStatus;
use App\Models\Coupon;
use App\Models\Organization;
use App\Support\Billing\BillingPortal;
use App\Support\Billing\ConversationUsage;
use App\Support\Billing\CouponCode;
use App\Support\Billing\CouponDiscount;
use App\Support\Billing\Plan;
use App\Support\Billing\SubscriptionCheckout;
use App\Support\Formatter;
use App\Support\Live\CurrentOrganization;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Meu plano: a situação (teste grátis, ativo ou pausado), quantas conversas o assistente atendeu no mês, a próxima
 * cobrança na moeda do cliente e um botão principal. Trocar cartão e cancelar abrem a página do Stripe. Antes de assinar,
 * o cliente pode pôr um cupom ("Tem um cupom?"), que fica na sessão e vai aplicado ao pagamento.
 */
new #[Title('Meu plano')] class extends Component
{
    /**
     * Volta da página do Stripe sem conseguir abri-la (?aviso=indisponivel).
     */
    public bool $unavailable = false;

    /**
     * Código digitado no campo "Tem um cupom?".
     */
    public string $couponInput = '';

    public function mount(CouponCode $couponCode): void
    {
        abort_if($this->organization() === null, 404);

        $this->unavailable = request()->query('aviso') === 'indisponivel';

        // Cupom do link que não vale mais: avisa uma vez e esquece.
        $stored = $couponCode->stored();

        if ($stored !== null && ($problem = $couponCode->problemWith($couponCode->find($stored))) !== null) {
            $couponCode->forget();
            $this->couponInput = $stored;
            $this->addError('couponInput', CouponCode::problemMessage($problem));
        }
    }

    public function applyCoupon(CouponCode $couponCode): void
    {
        $code = CouponCode::normalize($this->couponInput);

        if ($code === '') {
            $this->addError('couponInput', __('Digite o código do cupom.'));

            return;
        }

        $problem = $couponCode->problemWith($couponCode->find($code));

        if ($problem !== null) {
            $this->addError('couponInput', CouponCode::problemMessage($problem));

            return;
        }

        $couponCode->remember($code);
        $this->couponInput = '';
        unset($this->appliedCoupon);
    }

    public function removeCoupon(CouponCode $couponCode): void
    {
        $couponCode->forget();
        unset($this->appliedCoupon);
    }

    /**
     * O campo do cupom só aparece para quem ainda vai abrir a página de pagamento do plano.
     */
    #[Computed]
    public function canUseCoupon(): bool
    {
        return in_array($this->status, ['trial', 'paused'], true)
            && $this->pauseReason !== PlanPauseReason::Admin
            && app(SubscriptionCheckout::class)->canStart($this->organization);
    }

    #[Computed]
    public function appliedCoupon(): ?Coupon
    {
        return app(CouponCode::class)->current();
    }

    #[Computed]
    public function organization(): ?Organization
    {
        return app(CurrentOrganization::class)->ofSignedInUser();
    }

    /**
     * Situação do plano mostrada no topo: pausado (inclui o teste que acabou), teste grátis ou ativo.
     *
     * @return 'trial'|'active'|'paused'
     */
    #[Computed]
    public function status(): string
    {
        return match (true) {
            $this->organization->planPauseReason() !== null => 'paused',
            $this->organization->plan_status === PlanStatus::Trial => 'trial',
            default => 'active',
        };
    }

    #[Computed]
    public function pauseReason(): ?PlanPauseReason
    {
        return $this->organization->planPauseReason();
    }

    #[Computed]
    public function price(): string
    {
        return Plan::formattedPriceFor($this->organization);
    }

    /**
     * Conversas do mês: quantas, o limite, a porcentagem da barra e o nível do aviso.
     *
     * @return array{count: int, limit: int, percent: int, level: 'ok'|'near'|'over', renews_at: string}
     */
    #[Computed]
    public function usage(): array
    {
        $usage = app(ConversationUsage::class);
        $count = $usage->count($this->organization);
        $limit = Plan::conversationLimit();

        return [
            'count' => $count,
            'limit' => $limit,
            'percent' => $limit > 0 ? (int) min(100, round($count / $limit * 100)) : 0,
            'level' => match (true) {
                $count > $limit => 'over',
                $count >= Plan::conversationWarningThreshold() => 'near',
                default => 'ok',
            },
            'renews_at' => Formatter::date($usage->cycleEndsAt($this->organization)),
        ];
    }

    /**
     * Próxima cobrança do plano ativo (o ciclo do contador acompanha o da cobrança).
     */
    #[Computed]
    public function nextChargeAt(): string
    {
        return Formatter::date(app(ConversationUsage::class)->cycleEndsAt($this->organization));
    }

    /**
     * Desconto de cupom que ainda vale na próxima cobrança do plano ativo (nulo sem desconto ou com o plano terminando).
     *
     * @return array{coupon: Coupon, months_left: ?int}|null
     */
    #[Computed]
    public function discount(): ?array
    {
        if ($this->status !== 'active' || $this->endsAt !== null) {
            return null;
        }

        return app(CouponDiscount::class)->inEffectFor($this->organization);
    }

    /**
     * Data em que o plano cancelado termina (nula se não foi cancelado).
     */
    #[Computed]
    public function endsAt(): ?string
    {
        $subscription = $this->organization->subscription(SubscriptionCheckout::SUBSCRIPTION);

        return $subscription?->onGracePeriod() ? Formatter::date($subscription->ends_at) : null;
    }

    /**
     * Data em que o teste grátis acaba.
     */
    #[Computed]
    public function trialEndsAt(): ?string
    {
        return $this->organization->trial_ends_at === null ? null : Formatter::date($this->organization->trial_ends_at);
    }

    /**
     * Trocar cartão e cancelar só aparecem para quem já tem uma assinatura no Stripe.
     */
    #[Computed]
    public function canManageCard(): bool
    {
        return app(BillingPortal::class)->canOpen($this->organization);
    }
};
?>

<div class="mx-auto w-full max-w-2xl pb-8">
    <x-page-header :title="__('Meu plano')" :back="route('mais')" />

    @if ($unavailable)
        <div class="mb-4 flex items-center gap-3 rounded-card bg-warning-soft p-4 text-warning-strong" role="status" data-plan-notice>
            <x-icon name="clock" class="shrink-0" />
            <p>{{ __('Não deu para abrir agora. Tente de novo daqui a pouco.') }}</p>
        </div>
    @endif

    {{-- Situação e botão principal --}}
    <x-card class="flex flex-col gap-4" data-plan-status="{{ $this->status }}">
        <div class="flex items-center gap-4">
            <span @class([
                'grid size-12 shrink-0 place-items-center rounded-full',
                'bg-danger-soft text-danger' => $this->status === 'paused',
                'bg-brand-soft text-brand' => $this->status === 'trial',
                'bg-success-soft text-success' => $this->status === 'active',
            ])>
                <x-icon :name="match ($this->status) { 'paused' => 'pause', 'trial' => 'clock', default => 'check-circle' }" />
            </span>
            <div class="min-w-0 flex-1">
                @if ($this->status === 'paused')
                    <p class="text-lg font-bold text-ink">{{ __('Pausado') }}</p>
                    <p class="text-sm text-muted">
                        @switch($this->pauseReason)
                            @case(\App\Enums\PlanPauseReason::TrialEnded)
                                {{ __('Seu teste grátis acabou. O assistente parou de responder.') }}
                                @break
                            @case(\App\Enums\PlanPauseReason::SubscriptionEnded)
                                {{ __('Seu plano foi encerrado. O assistente parou de responder.') }}
                                @break
                            @case(\App\Enums\PlanPauseReason::Admin)
                                {{ __('Nossa equipe pausou seu assistente. Fale com a gente em "Ajuda e suporte".') }}
                                @break
                            @default
                                {{ __('Não conseguimos receber seu pagamento. O assistente parou de responder.') }}
                        @endswitch
                    </p>
                @elseif ($this->status === 'trial')
                    <p class="text-lg font-bold text-ink">{{ trans_choice('Teste grátis — falta :count dia|Teste grátis — faltam :count dias', $this->organization->trialDaysLeft()) }}</p>
                    <p class="text-sm text-muted">{{ __('Seu teste acaba em :date.', ['date' => $this->trialEndsAt]) }}</p>
                @else
                    <p class="text-lg font-bold text-ink">{{ __('Ativo') }}</p>
                    <p class="text-sm text-muted">{{ __('Seu assistente está respondendo no WhatsApp.') }}</p>
                @endif
            </div>
        </div>

        {{-- Valor e próxima cobrança, na moeda do cliente --}}
        <dl class="grid grid-cols-2 gap-3 rounded-control bg-background p-4">
            <div>
                <dt class="text-sm text-muted">{{ __('Valor') }}</dt>
                <dd class="text-lg font-bold text-ink" data-plan-price>{{ __(':price por mês', ['price' => $this->price]) }}</dd>
            </div>
            <div>
                @if ($this->status === 'active' && $this->endsAt)
                    <dt class="text-sm text-muted">{{ __('Seu plano termina em') }}</dt>
                    <dd class="text-lg font-bold text-ink">{{ $this->endsAt }}</dd>
                @elseif ($this->status === 'active')
                    <dt class="text-sm text-muted">{{ __('Próxima cobrança') }}</dt>
                    <dd class="text-lg font-bold text-ink" data-plan-next-charge>{{ $this->nextChargeAt }}</dd>
                @elseif ($this->status === 'trial')
                    <dt class="text-sm text-muted">{{ __('Primeira cobrança') }}</dt>
                    <dd class="text-lg font-bold text-ink">{{ __('Só quando você assinar') }}</dd>
                @elseif ($this->pauseReason === \App\Enums\PlanPauseReason::Admin)
                    <dt class="text-sm text-muted">{{ __('Para voltar') }}</dt>
                    <dd class="text-lg font-bold text-ink">{{ __('Fale com a gente') }}</dd>
                @else
                    <dt class="text-sm text-muted">{{ __('Para voltar') }}</dt>
                    <dd class="text-lg font-bold text-ink">{{ __('Pague e ele volta na hora') }}</dd>
                @endif
            </div>
        </dl>

        @if ($this->discount)
            {{-- Desconto de cupom que ainda vale para a próxima cobrança --}}
            <div class="flex items-center gap-3 rounded-control bg-success-soft p-4" data-plan-discount="{{ $this->discount['coupon']->code }}">
                <x-icon name="tag" class="text-success" />
                <div class="min-w-0 flex-1">
                    <p class="font-bold text-ink">{{ __('Desconto :code: −:discount', ['code' => $this->discount['coupon']->code, 'discount' => \App\Support\Billing\CouponDiscount::label($this->discount['coupon'], $this->organization)]) }}</p>
                    <p class="text-sm text-muted">
                        @if ($this->discount['months_left'] === null)
                            {{ __('Todo mês') }}
                        @else
                            {{ trans_choice('Por mais :count mês|Por mais :count meses', $this->discount['months_left']) }}
                        @endif
                    </p>
                    <p class="text-sm font-semibold text-ink" data-plan-discounted-price>{{ __('Próxima cobrança: :price', ['price' => \App\Support\Billing\CouponDiscount::formattedDiscountedPrice($this->discount['coupon'], $this->organization)]) }}</p>
                </div>
            </div>
        @endif

        @if ($this->canUseCoupon)
            @if ($this->appliedCoupon)
                <div class="flex items-center gap-3 rounded-control bg-success-soft p-4" data-plan-coupon="{{ $this->appliedCoupon->code }}">
                    <x-icon name="tag" class="text-success" />
                    <div class="min-w-0 flex-1">
                        <p class="font-bold text-ink">{{ __('Cupom :code', ['code' => $this->appliedCoupon->code]) }}</p>
                        <p class="text-sm text-muted">{{ \App\Support\Billing\CouponCode::describe($this->appliedCoupon, $this->organization) }}</p>
                        <p class="text-sm font-semibold text-ink" data-plan-coupon-price>{{ __('Com o cupom: :price', ['price' => \App\Support\Billing\CouponDiscount::formattedDiscountedPrice($this->appliedCoupon, $this->organization)]) }}</p>
                    </div>
                    <x-button type="button" variant="ghost" size="sm" wire:click="removeCoupon">{{ __('Tirar') }}</x-button>
                </div>
            @else
                <details class="group" @if ($errors->has('couponInput')) open @endif data-plan-coupon-form>
                    <summary class="inline-flex min-h-11 cursor-pointer list-none items-center gap-2 font-semibold text-brand">
                        <x-icon name="tag" class="size-5" />
                        {{ __('Tem um cupom?') }}
                    </summary>
                    <form wire:submit="applyCoupon" class="mt-3 flex items-start gap-2">
                        <div class="min-w-0 flex-1">
                            <x-input wire:model="couponInput" :aria-label="__('Código do cupom')" :placeholder="__('Ex.: AMIGO20')" autocomplete="off" autocapitalize="characters" class="uppercase" />
                        </div>
                        <x-button type="submit" variant="secondary">{{ __('Usar') }}</x-button>
                    </form>
                </details>
            @endif
        @endif

        @if ($this->status === 'paused' && $this->pauseReason === \App\Enums\PlanPauseReason::Admin)
            {{-- Pausado pela equipe: pagar não reativa; o cliente fala com o suporte. --}}
        @elseif ($this->status === 'paused')
            <form method="POST" action="{{ route('assinatura.iniciar') }}" data-plan-action="reactivate">
                @csrf
                <x-button type="submit" size="lg" variant="danger" icon="credit-card" block>{{ __('Pagar e reativar') }}</x-button>
            </form>
        @elseif ($this->status === 'trial')
            <form method="POST" action="{{ route('assinatura.iniciar') }}" data-plan-action="subscribe">
                @csrf
                <x-button type="submit" size="lg" icon="check" block>{{ __('Assinar') }}</x-button>
            </form>
        @elseif ($this->canManageCard)
            <form method="POST" action="{{ route('meu-plano.trocar-cartao') }}" data-plan-action="change-card">
                @csrf
                <x-button type="submit" size="lg" icon="credit-card" block>{{ __('Trocar cartão') }}</x-button>
            </form>
        @endif
    </x-card>

    {{-- Uso do mês --}}
    <section class="mt-6" aria-labelledby="uso-do-mes">
        <h2 id="uso-do-mes" class="mb-2 text-sm font-semibold text-muted">{{ __('Conversas deste mês') }}</h2>
        <x-card data-plan-usage="{{ $this->usage['level'] }}">
            <p class="text-lg font-bold text-ink">{{ __(':count de :limit conversas', ['count' => $this->usage['count'], 'limit' => $this->usage['limit']]) }}</p>
            <div
                class="mt-3 h-3 w-full overflow-hidden rounded-full bg-line"
                role="progressbar"
                aria-label="{{ __('Conversas deste mês') }}"
                aria-valuemin="0"
                aria-valuemax="{{ $this->usage['limit'] }}"
                aria-valuenow="{{ min($this->usage['count'], $this->usage['limit']) }}"
                aria-valuetext="{{ __(':count de :limit conversas', ['count' => $this->usage['count'], 'limit' => $this->usage['limit']]) }}"
            >
                <div @class([
                    'h-full rounded-full',
                    'bg-brand' => $this->usage['level'] === 'ok',
                    'bg-warning' => $this->usage['level'] === 'near',
                    'bg-danger' => $this->usage['level'] === 'over',
                ]) style="width: {{ $this->usage['percent'] }}%"></div>
            </div>
            <p class="mt-3 text-sm text-muted">
                @if ($this->usage['level'] === 'over')
                    {{ __('Passou do limite, mas o assistente continua respondendo. A contagem recomeça em :date.', ['date' => $this->usage['renews_at']]) }}
                @else
                    {{ __('Cada cliente atendido pelo assistente conta uma vez. A contagem recomeça em :date.', ['date' => $this->usage['renews_at']]) }}
                @endif
            </p>
        </x-card>
    </section>

    {{-- Cancelar: discreto, só para quem tem plano ativo e ainda não cancelou --}}
    @if ($this->status === 'active' && $this->canManageCard && ! $this->endsAt)
        <form method="POST" action="{{ route('meu-plano.cancelar') }}" class="mt-6" data-plan-action="cancel">
            @csrf
            <x-button type="submit" variant="ghost" block>{{ __('Cancelar o plano') }}</x-button>
        </form>
    @endif
</div>
