<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ChargeStatus;
use App\Http\Controllers\Controller;
use App\Models\SubscriptionCharge;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * Pagamentos no admin: cobranças do mês (pagas e recusadas), total recebido por moeda e as falhas de pagamento.
 */
class PaymentController extends Controller
{
    public function __invoke(Request $request): View
    {
        $validated = $request->validate([
            'mes' => ['nullable', 'date_format:Y-m'],
        ]);

        $currentMonth = now()->startOfMonth();
        $month = isset($validated['mes'])
            ? Carbon::createFromFormat('Y-m-d', $validated['mes'].'-01')->startOfDay()
            : $currentMonth->copy();

        if ($month->greaterThan($currentMonth)) {
            $month = $currentMonth->copy();
        }

        $period = [$month->copy(), $month->copy()->endOfMonth()];

        $receivedByCurrency = SubscriptionCharge::query()
            ->where('status', ChargeStatus::Paid)
            ->whereBetween('charged_at', $period)
            ->selectRaw('currency, SUM(amount) as total, COUNT(*) as charges')
            ->groupBy('currency')
            ->orderBy('currency')
            ->get();

        $failures = SubscriptionCharge::query()
            ->with('organization:id,name')
            ->where('status', ChargeStatus::Failed)
            ->whereBetween('charged_at', $period)
            ->latest('charged_at')
            ->latest('id')
            ->get();

        $charges = SubscriptionCharge::query()
            ->with(['organization:id,name', 'coupon:id,code'])
            ->whereBetween('charged_at', $period)
            ->latest('charged_at')
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('admin.payments.index', [
            'month' => $month,
            'previousMonth' => $month->copy()->subMonth()->format('Y-m'),
            'nextMonth' => $month->lessThan($currentMonth) ? $month->copy()->addMonth()->format('Y-m') : null,
            'receivedByCurrency' => $receivedByCurrency,
            'failures' => $failures,
            'charges' => $charges,
        ]);
    }
}
