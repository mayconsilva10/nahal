<?php

namespace App\Support\Admin;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Ponto único para registrar ações críticas no log de auditoria (`audit_logs`).
 * Toda ação feita no admin passa por aqui. Por padrão, o autor é quem está logado e o IP é o da requisição.
 */
class Audit
{
    /**
     * @param  string  $action  O que foi feito, no formato "area.acao" (ex.: "admin.login", "organization.plan_changed").
     * @param  Model|null  $target  Em quem ou no que (organização, usuário, cupom...).
     * @param  array<string, mixed>  $data  Detalhes (valores antes e depois, motivo...). Nunca senhas nem chaves.
     */
    public static function record(string $action, ?Model $target = null, array $data = [], ?User $actor = null): AuditLog
    {
        $actor ??= Auth::user();

        return AuditLog::create([
            'user_id' => $actor?->getKey(),
            'action' => $action,
            'target_type' => $target?->getMorphClass(),
            'target_id' => $target?->getKey(),
            'data' => $data === [] ? null : $data,
            'ip_address' => request()->ip(),
        ]);
    }
}
