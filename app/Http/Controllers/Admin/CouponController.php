<?php

namespace App\Http\Controllers\Admin;

use App\Enums\CouponDiscountType;
use App\Enums\CouponDuration;
use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Support\Admin\Audit;
use App\Support\Admin\CouponGateway;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

/**
 * Cupons de desconto no admin: lista com busca, novo cupom (criado no Stripe), "Criar parecido", desativar e reativar.
 */
class CouponController extends Controller
{
    /** Fuso usado para a validade escolhida no admin (o cupom vale até o fim desse dia). */
    public const TIMEZONE = 'America/Sao_Paulo';

    public const MAX_MONTHS = 36;

    public function __construct(private CouponGateway $gateway) {}

    public function index(Request $request): View
    {
        $filters = $request->validate(['busca' => ['nullable', 'string', 'max:100']]);
        $search = trim((string) ($filters['busca'] ?? ''));

        $coupons = Coupon::query()
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('code', 'like', '%'.strtoupper($search).'%')
                ->orWhere('notes', 'like', "%{$search}%")))
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('admin.coupons.index', ['coupons' => $coupons, 'search' => $search]);
    }

    public function create(Request $request): View
    {
        $template = $request->integer('parecido') > 0 ? Coupon::find($request->integer('parecido')) : null;

        return view('admin.coupons.create', [
            'template' => $template,
            'currencies' => self::currencies(),
            'maxMonths' => self::MAX_MONTHS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['codigo' => strtoupper(trim((string) $request->input('codigo')))]);

        $currencyRules = collect(self::currencies())->mapWithKeys(fn (string $currency): array => [
            'valor_'.$currency => ['exclude_unless:tipo,'.CouponDiscountType::Fixed->value, 'required', 'numeric', 'min:0.01', 'max:100000'],
        ])->all();

        $validated = $request->validate([
            'codigo' => ['required', 'string', 'min:3', 'max:40', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('coupons', 'code')],
            'tipo' => ['required', Rule::enum(CouponDiscountType::class)],
            'porcentagem' => ['exclude_unless:tipo,'.CouponDiscountType::Percent->value, 'required', 'integer', 'min:1', 'max:100'],
            ...$currencyRules,
            'duracao' => ['required', Rule::enum(CouponDuration::class)],
            'meses' => ['exclude_unless:duracao,'.CouponDuration::Repeating->value, 'required', 'integer', 'min:1', 'max:'.self::MAX_MONTHS],
            'limite' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'validade' => ['nullable', 'date', 'after_or_equal:'.now(self::TIMEZONE)->toDateString()],
            'observacao' => ['nullable', 'string', 'max:500'],
        ], [
            'codigo.required' => 'Escreva o código do cupom.',
            'codigo.min' => 'O código precisa ter de 3 a 40 letras ou números.',
            'codigo.max' => 'O código precisa ter de 3 a 40 letras ou números.',
            'codigo.regex' => 'Use só letras, números, hífen ou sublinhado, sem espaço nem acento.',
            'codigo.unique' => 'Já existe um cupom com esse código. Escolha outro.',
            'tipo.*' => 'Escolha o tipo de desconto.',
            'porcentagem.*' => 'A porcentagem vai de 1 a 100.',
            'valor_*.*' => 'Preencha o desconto de cada moeda (maior que zero).',
            'duracao.*' => 'Escolha por quanto tempo o desconto vale.',
            'meses.*' => 'Escolha de 1 a '.self::MAX_MONTHS.' meses.',
            'limite.*' => 'O limite de usos precisa ser um número a partir de 1.',
            'validade.*' => 'A validade precisa ser hoje ou uma data futura.',
            'observacao.*' => 'A observação pode ter até 500 letras.',
        ]);

        $type = CouponDiscountType::from($validated['tipo']);
        $duration = CouponDuration::from($validated['duracao']);

        $coupon = [
            'code' => $validated['codigo'],
            'discount_type' => $type,
            'percent_off' => $type === CouponDiscountType::Percent ? (int) $validated['porcentagem'] : null,
            'amounts_off' => $type === CouponDiscountType::Fixed
                ? collect(self::currencies())->mapWithKeys(fn (string $currency): array => [
                    $currency => (int) round((float) $validated['valor_'.$currency] * 100),
                ])->all()
                : null,
            'duration' => $duration,
            'duration_in_months' => $duration === CouponDuration::Repeating ? (int) $validated['meses'] : null,
            'max_redemptions' => isset($validated['limite']) ? (int) $validated['limite'] : null,
            'expires_at' => isset($validated['validade'])
                ? Carbon::parse($validated['validade'], self::TIMEZONE)->endOfDay()
                : null,
        ];

        try {
            $stripeIds = $this->gateway->create($coupon);
        } catch (Throwable $exception) {
            report($exception);

            return back()->withInput()->with('admin_error', 'O Stripe não aceitou o cupom e nada foi salvo. Confira os dados e tente de novo. (Resposta do Stripe: '.$exception->getMessage().')');
        }

        $created = Coupon::create([
            ...$coupon,
            'stripe_coupon_id' => $stripeIds['coupon'],
            'stripe_promotion_code_id' => $stripeIds['promotion_code'],
            'notes' => $validated['observacao'] ?? null,
        ]);

        Audit::record('coupon.created', $created, [
            'code' => $created->code,
            'discount' => $created->discountLabel(),
            'duration' => $created->durationLabel(),
            'max_redemptions' => $created->max_redemptions,
            'expires_at' => $created->expires_at?->toIso8601String(),
        ]);

        return to_route('admin.cupons.index')->with('admin_status', 'Cupom '.$created->code.' criado.');
    }

    public function deactivate(Request $request, Coupon $coupon): RedirectResponse
    {
        return $this->changeActive($request, $coupon, false);
    }

    public function activate(Request $request, Coupon $coupon): RedirectResponse
    {
        return $this->changeActive($request, $coupon, true);
    }

    private function changeActive(Request $request, Coupon $coupon, bool $active): RedirectResponse
    {
        $request->validate(['confirmar' => ['accepted']], ['confirmar.accepted' => 'Marque a confirmação para continuar.']);

        if ($coupon->active === $active) {
            return back()->with('admin_error', $active ? 'Este cupom já está ativo.' : 'Este cupom já está desativado.');
        }

        if ($active && ($coupon->isExpired() || $coupon->isExhausted())) {
            return back()->with('admin_error', 'Este cupom venceu ou chegou ao limite de usos e não pode voltar. Use "Criar parecido" para fazer outro.');
        }

        try {
            $this->gateway->setActive($coupon, $active);
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('admin_error', 'O Stripe não aceitou a mudança e nada foi alterado. Tente de novo. (Resposta do Stripe: '.$exception->getMessage().')');
        }

        $coupon->update(['active' => $active]);

        Audit::record($active ? 'coupon.activated' : 'coupon.deactivated', $coupon, ['code' => $coupon->code]);

        return to_route('admin.cupons.index')->with('admin_status', 'Cupom '.$coupon->code.($active ? ' reativado.' : ' desativado.'));
    }

    /**
     * Moedas do plano (as mesmas de `config/billing.php`): um valor de desconto fixo para cada uma.
     *
     * @return list<string>
     */
    public static function currencies(): array
    {
        return array_keys(config('billing.prices'));
    }
}
