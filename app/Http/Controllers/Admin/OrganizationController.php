<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PlanStatus;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Organization;
use App\Support\Admin\OrganizationPlanActions;
use App\Support\Billing\ConversationUsage;
use App\Support\Billing\Plan;
use App\Support\Localization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Clientes no admin: lista com busca e filtros, ficha do cliente e as ações de plano (estender teste, pausar, reativar).
 */
class OrganizationController extends Controller
{
    public function __construct(private OrganizationPlanActions $actions) {}

    public function index(Request $request, ConversationUsage $usage): View
    {
        $filters = $request->validate([
            'busca' => ['nullable', 'string', 'max:100'],
            'pais' => ['nullable', Rule::in(array_keys(Localization::countries()))],
            'situacao' => ['nullable', Rule::enum(PlanStatus::class)],
        ]);

        $search = trim((string) ($filters['busca'] ?? ''));

        $organizations = Organization::query()
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")
                ->orWhereHas('users', fn (Builder $users) => $users
                    ->where('email', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%"))))
            ->when($filters['pais'] ?? null, fn (Builder $query, string $country) => $query->where('country', $country))
            ->when($filters['situacao'] ?? null, fn (Builder $query, string $status) => $query->where('plan_status', $status))
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        $conversationsByOrganization = $organizations->getCollection()
            ->mapWithKeys(fn (Organization $organization): array => [$organization->id => $usage->count($organization)]);

        return view('admin.organizations.index', [
            'organizations' => $organizations,
            'conversations' => $conversationsByOrganization,
            'conversationLimit' => Plan::conversationLimit(),
            'filters' => ['busca' => $search, 'pais' => $filters['pais'] ?? '', 'situacao' => $filters['situacao'] ?? ''],
        ]);
    }

    public function show(Organization $organization, ConversationUsage $usage): View
    {
        $organization->load('users');

        return view('admin.organizations.show', [
            'organization' => $organization,
            'conversationCount' => $usage->count($organization),
            'conversationLimit' => Plan::conversationLimit(),
            'cycleEndsAt' => $usage->cycleEndsAt($organization),
            'actions' => $this->actions,
            'maxExtraTrialDays' => OrganizationPlanActions::MAX_EXTRA_TRIAL_DAYS,
            'logs' => AuditLog::with('user')
                ->where('target_type', $organization->getMorphClass())
                ->where('target_id', $organization->id)
                ->latest('id')
                ->limit(10)
                ->get(),
        ]);
    }

    public function extendTrial(Request $request, Organization $organization): RedirectResponse
    {
        $validated = $request->validate([
            'dias' => ['required', 'integer', 'min:1', 'max:'.OrganizationPlanActions::MAX_EXTRA_TRIAL_DAYS],
            'confirmar' => ['accepted'],
        ], [
            'dias.*' => 'Escolha de 1 a '.OrganizationPlanActions::MAX_EXTRA_TRIAL_DAYS.' dias.',
            'confirmar.accepted' => 'Marque a confirmação para continuar.',
        ]);

        if (! $this->actions->canExtendTrial($organization)) {
            return back()->with('admin_error', 'Este cliente já paga o plano. Não dá para estender o teste.');
        }

        $this->actions->extendTrial($organization, (int) $validated['dias']);

        return to_route('admin.clientes.show', $organization)->with('admin_status', 'Teste estendido.');
    }

    public function pause(Request $request, Organization $organization): RedirectResponse
    {
        $request->validate(['confirmar' => ['accepted']], ['confirmar.accepted' => 'Marque a confirmação para continuar.']);

        if (! $this->actions->canPause($organization)) {
            return back()->with('admin_error', 'Este cliente já está pausado.');
        }

        $this->actions->pause($organization);

        return to_route('admin.clientes.show', $organization)->with('admin_status', 'Assistente pausado.');
    }

    public function reactivate(Request $request, Organization $organization): RedirectResponse
    {
        $request->validate(['confirmar' => ['accepted']], ['confirmar.accepted' => 'Marque a confirmação para continuar.']);

        if (! $this->actions->canReactivate($organization)) {
            return back()->with('admin_error', 'Não dá para reativar: o cliente não tem plano pago nem dias de teste. Estenda o teste primeiro.');
        }

        $this->actions->reactivate($organization);

        return to_route('admin.clientes.show', $organization)->with('admin_status', 'Assistente reativado.');
    }
}
