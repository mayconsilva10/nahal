<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;

/**
 * Pessoa que entra no ServiceFlow. Pertence a uma organização (o negócio) e só vê os dados dela.
 * A senha é opcional: quem entra só com Google, Facebook ou Apple não tem senha.
 */
class User extends Authenticatable implements HasLocalePreference
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * A organização não entra aqui: o usuário é criado por `$organization->users()->create(...)`.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'avatar_url',
        'locale',
        'terms_accepted_at',
        'terms_version',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
            'terms_accepted_at' => 'datetime',
        ];
    }

    /**
     * Campos que registram a aceitação dos Termos de uso e da Política de privacidade agora, na versão em vigor.
     *
     * @return array{terms_accepted_at: Carbon, terms_version: string}
     */
    public static function termsAcceptance(): array
    {
        return [
            'terms_accepted_at' => now(),
            'terms_version' => (string) config('serviceflow.legal.version'),
        ];
    }

    /**
     * Pode abrir a área administrativa: marcado em `is_admin` ou com o e-mail em ADMIN_EMAILS (config/admin.php).
     */
    public function isAdmin(): bool
    {
        return (bool) $this->is_admin
            || in_array(mb_strtolower((string) $this->email), config('admin.emails'), true);
    }

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * Contas do Google, Facebook ou Apple ligadas a este usuário.
     *
     * @return HasMany<SocialAccount, $this>
     */
    public function socialAccounts(): HasMany
    {
        return $this->hasMany(SocialAccount::class);
    }

    /**
     * Pode entrar com e-mail e senha (tem os dois).
     */
    public function canSignInWithPassword(): bool
    {
        return filled($this->getAuthPassword()) && filled($this->email);
    }

    /**
     * Desligar uma conta social não pode deixar a pessoa sem nenhum jeito de entrar.
     */
    public function canDisconnectSocialAccount(): bool
    {
        return $this->canSignInWithPassword() || $this->socialAccounts()->count() > 1;
    }

    /**
     * Idioma dos e-mails e notificações enviados a esta pessoa.
     */
    public function preferredLocale(): ?string
    {
        return $this->locale;
    }
}
