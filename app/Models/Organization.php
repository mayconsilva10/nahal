<?php

namespace App\Models;

use App\Enums\PlanPauseReason;
use App\Enums\PlanStatus;
use App\Support\Billing\Plan;
use Database\Factories\OrganizationFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Laravel\Cashier\Billable;

/**
 * Negócio do prestador: perfil (cadastro + entrevista), catálogo e dados do WhatsApp são separados por organização.
 * É o cliente cobrável do Stripe (Cashier): o plano, o teste grátis e a assinatura são da organização, não do usuário.
 */
class Organization extends Model
{
    /** @use HasFactory<OrganizationFactory> */
    use Billable, HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'country',
        'currency',
        'timezone',
        'assistant_locale',
        'pending_profile',
        'legal_name',
        'document',
        'owner_name',
        'activity',
        'city',
        'region',
        'phone',
        'email',
        'services_summary',
        'instagram',
        'facebook',
        'website',
        'zip_code',
        'street',
        'address_number',
        'address_complement',
        'neighborhood',
        'share_address',
        'knowledge_progress',
        'interview',
        'auto_reply',
        'assistant_permissions',
        'working_hours',
        'dismissed_alerts',
        'trial_ends_at',
        'plan_status',
        'plan_pause_reason',
        'plan_paused_at',
        'billing_cycle_started_at',
        'trial_warning_sent_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'knowledge_progress' => 'integer',
            'interview' => 'array',
            'auto_reply' => 'boolean',
            'share_address' => 'boolean',
            'pending_profile' => 'boolean',
            'assistant_permissions' => 'array',
            'working_hours' => 'array',
            'dismissed_alerts' => 'array',
            'trial_ends_at' => 'datetime',
            'plan_status' => PlanStatus::class,
            'plan_pause_reason' => PlanPauseReason::class,
            'plan_paused_at' => 'datetime',
            'billing_cycle_started_at' => 'datetime',
            'trial_warning_sent_at' => 'datetime',
        ];
    }

    /**
     * Toda conta nova começa no teste grátis, sem cartão, contado a partir da criação.
     */
    protected static function booted(): void
    {
        static::creating(function (Organization $organization): void {
            $organization->plan_status ??= PlanStatus::Trial;
            $organization->trial_ends_at ??= now()->addDays(Plan::trialDays());
            $organization->billing_cycle_started_at ??= now();
        });
    }

    /**
     * Dias que faltam do teste grátis (arredondado para cima; 0 quando acabou ou não está em teste).
     */
    public function trialDaysLeft(): int
    {
        if ($this->trial_ends_at === null || $this->trial_ends_at->isPast()) {
            return 0;
        }

        return (int) ceil(now()->diffInSeconds($this->trial_ends_at) / 86400);
    }

    /**
     * Do 10º dia do teste grátis até o fim dele, o painel e o e-mail avisam quantos dias faltam e o preço do plano.
     */
    public function isInTrialWarningPeriod(): bool
    {
        $daysLeft = $this->trialDaysLeft();

        return $this->plan_status === PlanStatus::Trial
            && $daysLeft > 0
            && $daysLeft <= Plan::trialWarningDaysLeft();
    }

    /**
     * O teste grátis acabou e a organização ainda não pagou.
     */
    public function hasEndedTrial(): bool
    {
        return $this->plan_status === PlanStatus::Trial
            && $this->trial_ends_at !== null
            && ! $this->trial_ends_at->isFuture();
    }

    /**
     * O assistente não responde no WhatsApp: plano pausado ou teste grátis acabado (antes mesmo do comando agendado
     * gravar a pausa). As mensagens recebidas continuam sendo guardadas e o painel continua aberto.
     */
    public function isAssistantPaused(): bool
    {
        return $this->plan_status === PlanStatus::Paused || $this->hasEndedTrial();
    }

    /**
     * Motivo da pausa para a faixa do painel (nulo quando o assistente está funcionando).
     */
    public function planPauseReason(): ?PlanPauseReason
    {
        if ($this->plan_status === PlanStatus::Paused) {
            return $this->plan_pause_reason ?? PlanPauseReason::PaymentFailed;
        }

        return $this->hasEndedTrial() ? PlanPauseReason::TrialEnded : null;
    }

    /**
     * Pausa o assistente. Nunca apaga dados: só muda a situação do plano.
     */
    public function pausePlan(PlanPauseReason $reason): void
    {
        if ($this->plan_status !== PlanStatus::Paused) {
            $this->plan_paused_at = now();
        }

        $this->plan_status = PlanStatus::Paused;
        $this->plan_pause_reason = $reason;
        $this->save();
    }

    /**
     * Organizações em teste grátis cujo teste já acabou.
     *
     * @param  Builder<Organization>  $query
     */
    public function scopeWithEndedTrial(Builder $query): void
    {
        $query->where('plan_status', PlanStatus::Trial)
            ->whereNotNull('trial_ends_at')
            ->where('trial_ends_at', '<=', now());
    }

    /**
     * Organizações no período do aviso do teste grátis que ainda não receberam o e-mail.
     *
     * @param  Builder<Organization>  $query
     */
    public function scopeAwaitingTrialWarning(Builder $query): void
    {
        $query->where('plan_status', PlanStatus::Trial)
            ->whereNull('trial_warning_sent_at')
            ->where('trial_ends_at', '>', now())
            ->where('trial_ends_at', '<=', now()->addDays(Plan::trialWarningDaysLeft()));
    }

    /**
     * O Stripe cobra na moeda de assinatura do país da organização (BRL, USD, EUR).
     */
    public function preferredCurrency(): string
    {
        return strtolower(Plan::currencyFor($this));
    }

    public function stripeName(): ?string
    {
        return $this->legal_name ?: $this->name;
    }

    public function stripeEmail(): ?string
    {
        return $this->email ?: $this->users()->oldest('id')->value('email');
    }

    /**
     * @return HasMany<WhatsAppAccount, $this>
     */
    public function whatsappAccounts(): HasMany
    {
        return $this->hasMany(WhatsAppAccount::class);
    }

    /**
     * @return HasMany<Contact, $this>
     */
    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class);
    }

    /**
     * @return HasMany<Conversation, $this>
     */
    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class);
    }

    /**
     * @return HasMany<Service, $this>
     */
    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }

    /**
     * @return HasMany<Product, $this>
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /**
     * @return HasMany<Quote, $this>
     */
    public function quotes(): HasMany
    {
        return $this->hasMany(Quote::class);
    }

    /**
     * @return HasMany<TriageScript, $this>
     */
    public function triageScripts(): HasMany
    {
        return $this->hasMany(TriageScript::class);
    }

    /**
     * @return HasMany<ServiceOrder, $this>
     */
    public function serviceOrders(): HasMany
    {
        return $this->hasMany(ServiceOrder::class);
    }

    /**
     * @return HasMany<Appointment, $this>
     */
    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * @return HasMany<Expense, $this>
     */
    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    /**
     * @return HasMany<SubscriptionCharge, $this>
     */
    public function subscriptionCharges(): HasMany
    {
        return $this->hasMany(SubscriptionCharge::class);
    }

    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
