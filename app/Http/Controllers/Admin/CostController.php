<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Admin\MonthlyCosts;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * Custos no admin: consumo de IA e templates do WhatsApp por organização no mês, custo estimado e margem.
 */
class CostController extends Controller
{
    public function __invoke(Request $request, MonthlyCosts $monthlyCosts): View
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

        $report = $monthlyCosts->forMonth($month);

        return view('admin.costs.index', [
            'month' => $month,
            'previousMonth' => $month->copy()->subMonth()->format('Y-m'),
            'nextMonth' => $month->lessThan($currentMonth) ? $month->copy()->addMonth()->format('Y-m') : null,
            'rows' => $report['rows'],
            'totals' => $report['totals'],
            'currency' => MonthlyCosts::currency(),
            'unitCosts' => [
                'ai_call' => MonthlyCosts::unitCost('ai_call'),
                'whatsapp_template' => MonthlyCosts::unitCost('whatsapp_template'),
            ],
        ]);
    }
}
