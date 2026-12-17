<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\WebhookFailure;
use App\Support\Admin\LaravelLogReader;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Logs no admin: erros do sistema (fim do log do Laravel), ações críticas (auditoria) e falhas de webhooks.
 */
class LogController extends Controller
{
    /**
     * Tipo do pedido do titular (filtro da tela) => ação gravada na auditoria.
     *
     * @var array<string, string>
     */
    public const DATA_REQUEST_ACTIONS = [
        'baixar' => 'privacy.data_exported',
        'apagar' => 'privacy.account_deleted',
    ];

    public function errors(Request $request, LaravelLogReader $reader): View
    {
        $validated = $request->validate([
            'nivel' => ['nullable', Rule::in(LaravelLogReader::LEVELS)],
            'data' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $level = $validated['nivel'] ?? null;
        $date = $validated['data'] ?? null;

        return view('admin.logs.errors', [
            'entries' => $reader->entries($level, $date),
            'levels' => LaravelLogReader::LEVELS,
            'level' => $level,
            'date' => $date,
            'hasFile' => $reader->file($date) !== null,
        ]);
    }

    public function audit(Request $request): View
    {
        $validated = $request->validate([
            'pessoa' => ['nullable', 'string', 'max:100'],
            'acao' => ['nullable', 'string', 'max:100'],
            ...$this->periodRules(),
        ]);

        $person = trim($validated['pessoa'] ?? '');
        $action = $validated['acao'] ?? null;

        $logs = $this->inPeriod(AuditLog::query(), $validated)
            ->with('user:id,name,email')
            ->when($person !== '', fn (Builder $query) => $query->whereHas('user', fn (Builder $user) => $user
                ->where('email', 'like', '%'.$person.'%')
                ->orWhere('name', 'like', '%'.$person.'%')))
            ->when($action !== null, fn (Builder $query) => $query->where('action', $action))
            ->latest('created_at')
            ->latest('id')
            ->paginate(30)
            ->withQueryString();

        return view('admin.logs.audit', [
            'logs' => $logs,
            'actions' => AuditLog::query()->distinct()->orderBy('action')->pluck('action'),
            'person' => $person,
            'action' => $action,
            'from' => $validated['de'] ?? null,
            'until' => $validated['ate'] ?? null,
        ]);
    }

    public function webhooks(Request $request): View
    {
        $validated = $request->validate([
            'origem' => ['nullable', Rule::in([WebhookFailure::STRIPE, WebhookFailure::WHATSAPP])],
            ...$this->periodRules(),
        ]);

        $source = $validated['origem'] ?? null;

        $failures = $this->inPeriod(WebhookFailure::query(), $validated)
            ->when($source !== null, fn (Builder $query) => $query->where('source', $source))
            ->latest('created_at')
            ->latest('id')
            ->paginate(30)
            ->withQueryString();

        return view('admin.logs.webhooks', [
            'failures' => $failures,
            'source' => $source,
            'from' => $validated['de'] ?? null,
            'until' => $validated['ate'] ?? null,
        ]);
    }

    /**
     * Pedidos dos titulares (LGPD/RGPD): "Baixar meus dados" e "Apagar minha conta", vindos da auditoria.
     */
    public function dataRequests(Request $request): View
    {
        $validated = $request->validate([
            'tipo' => ['nullable', Rule::in(array_keys(self::DATA_REQUEST_ACTIONS))],
            ...$this->periodRules(),
        ]);

        $type = $validated['tipo'] ?? null;

        $requests = $this->inPeriod(AuditLog::query(), $validated)
            ->whereIn('action', $type !== null ? [self::DATA_REQUEST_ACTIONS[$type]] : array_values(self::DATA_REQUEST_ACTIONS))
            ->with(['user:id,name,email', 'target'])
            ->latest('created_at')
            ->latest('id')
            ->paginate(30)
            ->withQueryString();

        return view('admin.logs.data-requests', [
            'requests' => $requests,
            'type' => $type,
            'from' => $validated['de'] ?? null,
            'until' => $validated['ate'] ?? null,
        ]);
    }

    /**
     * @return array<string, list<string>>
     */
    private function periodRules(): array
    {
        return [
            'de' => ['nullable', 'date_format:Y-m-d'],
            'ate' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:de'],
        ];
    }

    /**
     * Filtra por "de" e "até" (dias no fuso do app, o mesmo mostrado na tela).
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @param  array<string, mixed>  $validated
     * @return Builder<TModel>
     */
    private function inPeriod(Builder $query, array $validated): Builder
    {
        return $query
            ->when($validated['de'] ?? null, fn (Builder $query, string $from) => $query
                ->where('created_at', '>=', Carbon::createFromFormat('Y-m-d', $from)->startOfDay()))
            ->when($validated['ate'] ?? null, fn (Builder $query, string $until) => $query
                ->where('created_at', '<=', Carbon::createFromFormat('Y-m-d', $until)->endOfDay()));
    }
}
