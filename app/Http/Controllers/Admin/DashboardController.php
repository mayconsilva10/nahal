<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\View\View;

/**
 * Início do admin: atalhos para as áreas (clientes, pagamentos, cupons, logs) e as últimas ações registradas.
 */
class DashboardController extends Controller
{
    public function __invoke(): View
    {
        return view('admin.dashboard', [
            'recentLogs' => AuditLog::with('user')->latest('id')->limit(10)->get(),
        ]);
    }
}
