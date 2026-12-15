<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use Notifiable, SoftDeletes;

    protected $fillable = [
        'company_id', 'name', 'email', 'password', 'phone', 'status', 'last_login_at', 'client_id',
    ];

    protected $hidden = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'is_root' => 'boolean',
            'session_version' => 'integer',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    /**
     * `is_root` fica fora de `$fillable` de propósito: request nenhum cria conta
     * raiz. Ela nasce do seeder, que escreve a coluna direto.
     */
    protected static function booted(): void
    {
        // `deleting` dispara também no caminho do `forceDelete()` do SoftDeletes,
        // então uma guarda só cobre exclusão lógica e física.
        static::deleting(function (self $usuario) {
            if ($usuario->isRoot()) {
                $usuario->bloquear('não pode ser excluída');
            }
        });

        static::updating(function (self $usuario) {
            // Desligar a bandeira é a única porta para as guardas abaixo: quem deixa
            // de ser raiz passa a poder ser apagado no save seguinte. O seeder só liga
            // a bandeira, nunca desliga, então ele continua passando por aqui.
            if ($usuario->isDirty('is_root') && $usuario->getOriginal('is_root')) {
                $usuario->bloquear('perder a condição de conta raiz');
            }

            if (! $usuario->isRoot()) {
                return;
            }

            foreach (['email' => 'ter o e-mail trocado', 'company_id' => 'mudar de empresa'] as $coluna => $motivo) {
                if ($usuario->isDirty($coluna)) {
                    $usuario->bloquear($motivo);
                }
            }

            if ($usuario->isDirty('status') && $usuario->status !== 'active') {
                $usuario->bloquear('ser desativada');
            }
        });
    }

    private ?array $permissionCache = null;

    /** Versão em processo: invalida o memo mesmo em modelos já carregados. */
    private static int $permissionEpoch = 0;

    private ?int $permissionEpochSeen = null;

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class);
    }

    /** A ponte é `technicians.user_id`: quem tem ficha de campo tem uma ficha só. */
    public function technician(): HasOne
    {
        return $this->hasOne(Technician::class);
    }

    /**
     * A ponte do cliente final é `users.client_id`: a conta abre a própria
     * carteira e nada mais. Sem vínculo, a conta é do escritório e enxerga a
     * operação da empresa inteira — é isso que separa o papel de campo e de
     * cliente do papel administrativo.
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function isRoot(): bool
    {
        return (bool) $this->is_root;
    }

    public function hasTwoFactorEnabled(): bool
    {
        return filled($this->two_factor_secret) && $this->two_factor_confirmed_at !== null;
    }

    /**
     * Incrementa a versão de sessão da conta, revogando imediatamente cookies e
     * sessões antigas em outros dispositivos (inclusive com SESSION_DRIVER=cookie).
     */
    public function bumpSessionVersion(): int
    {
        $novaVersao = max(1, (int) ($this->session_version ?? 1)) + 1;
        $this->forceFill(['session_version' => $novaVersao])->save();

        return $novaVersao;
    }

    /** @throws \RuntimeException sempre: é chamado só quando a conta raiz seria alterada */
    private function bloquear(string $motivo): void
    {
        throw new \RuntimeException(
            "A conta raiz ({$this->email}) {$motivo}: ela é a identidade administrativa do ".
            'sistema, e a regra dela vale mesmo quando o request vier de um administrador.'
        );
    }

    /** Recebe a identidade já lida do cache de navegação. */
    public function setPermissionSlugs(array $slugs): void
    {
        $this->permissionCache = $slugs;
        $this->permissionEpochSeen = static::$permissionEpoch;
    }

    public static function forgetPermissionCache(): void
    {
        static::$permissionEpoch++;
    }

    /**
     * Permissões efetivas: união das permissões de todos os papéis do usuário.
     * A conta raiz tem o catálogo inteiro — domínio absoluto não pode depender de
     * uma linha em `role_user`, que um `sync` de papéis apagaria.
     * O resultado fica em memória por request para não recarregar a cada checagem.
     */
    public function permissionSlugs(): array
    {
        if ($this->permissionCache !== null && $this->permissionEpochSeen === static::$permissionEpoch) {
            return $this->permissionCache;
        }

        $this->permissionEpochSeen = static::$permissionEpoch;

        if ($this->isRoot()) {
            return $this->permissionCache = Permission::query()->pluck('slug')->all();
        }

        // A navegação já traz papéis e permissões do cache de identidade. Fora
        // dela (testes, jobs), a relação pode vir sem `permissions`: só nesse
        // caso voltamos a consultar.
        $roles = $this->relationLoaded('roles')
            && $this->roles->every(static fn (Role $role): bool => $role->relationLoaded('permissions'))
                ? $this->roles
                : $this->roles()->with('permissions')->get();

        return $this->permissionCache = $roles->pluck('permissions')
            ->flatten()
            ->pluck('slug')
            ->unique()
            ->values()
            ->all();
    }

    public function hasPermission(string $slug): bool
    {
        return in_array($slug, $this->permissionSlugs(), true);
    }

    public function hasAnyPermission(array $slugs): bool
    {
        return (bool) array_intersect($slugs, $this->permissionSlugs());
    }

    public function hasRole(string $slug): bool
    {
        return $this->roles->contains('slug', $slug);
    }

    public function isAdministrator(): bool
    {
        return $this->hasRole('administrator');
    }

    /**
     * Iniciais para o avatar: primeira e última palavra do nome. Sem foto
     * uploadada ainda, é a identificação que não depende de arquivo algum.
     */
    public function initials(): string
    {
        $palavras = preg_split('/\s+/', trim($this->name ?: '') ?: 'Usuario', -1, PREG_SPLIT_NO_EMPTY) ?: [];

        // "Administrador (demo)" renderizava "A(" no avatar: só token que começa
        // com letra é nome. Sem nenhum, fica a marca.
        $palavras = array_values(array_filter(
            $palavras,
            static fn (string $palavra): bool => (bool) preg_match('/^[\p{L}]/u', $palavra),
        ));

        if ($palavras === []) {
            return 'NF';
        }

        $primeira = $palavras[0];
        $ultima = $palavras[count($palavras) - 1];

        // Nome de uma palavra só repetiria a mesma letra duas vezes ("AA").
        if ($primeira === $ultima) {
            return mb_strtoupper(mb_substr($primeira, 0, 2));
        }

        return mb_strtoupper(mb_substr($primeira, 0, 1).mb_substr($ultima, 0, 1));
    }
}
