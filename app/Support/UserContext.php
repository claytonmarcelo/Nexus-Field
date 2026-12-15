<?php

namespace App\Support;

use App\Models\Company;
use App\Models\Permission;
use App\Models\Plan;
use App\Models\Role;
use App\Models\Technician;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Identidade de leitura da conta autenticada. Papeis, permissoes, empresa e
 * plano mudam pouco, mas eram consultados em toda navegacao - em banco remoto
 * isso virava varias idas ao banco antes mesmo do conteudo da pagina. O cache
 * curto protege essas leituras e o modelo recebe as relacoes ja prontas, sem
 * mudar o que as views e o TenantContext esperam encontrar.
 *
 * O cache guarda apenas arrays/escalares, nunca objetos Eloquent: com
 * 'serializable_classes' => false (config/cache.php), objetos guardados
 * voltam como __PHP_Incomplete_Class e quebravam toda pagina apos o login
 * (500 em Company e em Plan). Os modelos sao reconstruidos dos atributos.
 */
final class UserContext
{
    private const TTL_SECONDS = 300;

    /** Assinatura cancelada precisa barrar o login rapido, sem esperar o TTL cheio. */
    private const COMPANY_TTL_SECONDS = 30;

    private const VERSION_KEY = 'user-context:version';

    /** @var \WeakMap<User, true>|null */
    private static ?\WeakMap $hidratados = null;

    /** Anexa ao modelo tudo o que a sessao precisa para navegar sem ir ao banco. */
    public static function hydrate(User $user): void
    {
        if ($user->relationLoaded('roles') && $user->relationLoaded('company')) {
            return;
        }

        $data = self::data($user);

        $roles = new EloquentCollection(array_map(function (array $role): Role {
            $model = static::modelFromAttributes(Role::class, $role['attributes'] ?? []);
            $model->setRelation('permissions', new EloquentCollection(array_map(
                fn (array $permission): Permission => static::modelFromAttributes(Permission::class, $permission),
                $role['permissions'] ?? []
            )));

            return $model;
        }, $data['roles'] ?? []));

        $company = self::modelFromAttributes(Company::class, $data['company'] ?? null);
        $plan = $data['plan'] ?? null;
        $company?->setRelation('plan', is_array($plan) ? self::modelFromAttributes(Plan::class, $plan) : $plan);

        $user->setRelation('roles', $roles);
        $user->setRelation('company', $company);
        $user->setRelation('technician', self::modelFromAttributes(Technician::class, $data['technician'] ?? null));
        $user->setPermissionSlugs($data['permissions'] ?? []);
        self::track($user);
    }

    /** No login so a assinatura importa; papeis e plano entram no primeiro clique. */
    public static function hydrateCompany(User $user): void
    {
        if ($user->relationLoaded('company')) {
            return;
        }

        if (app()->runningUnitTests()) {
            $company = Company::query()->find($user->company_id);
        } else {
            $attributes = Cache::remember(
                'user-context:company:v3:'.self::version().':'.$user->id,
                now()->addSeconds(self::COMPANY_TTL_SECONDS),
                static fn (): ?array => Company::query()->find($user->company_id)?->getAttributes(),
            );
            $company = is_array($attributes) ? self::modelFromAttributes(Company::class, $attributes) : null;
        }

        $user->setRelation('company', $company);
        self::track($user);
    }

    /** Empresa cancelada nao entra - nem com a sessao ja aberta. */
    public static function companyIsActive(User $user): bool
    {
        if ($user->company_id === null) {
            return true;
        }

        self::hydrateCompany($user);

        return $user->company !== null && $user->company->isActive();
    }

    /** Mudou papel, permissao ou assinatura: a proxima navegacao rele do banco. */
    public static function invalidate(?User $user = null): void
    {
        User::forgetPermissionCache();

        foreach (self::$hidratados ?? [] as $hidratado => $_) {
            $hidratado->unsetRelation('roles');
            $hidratado->unsetRelation('company');
            $hidratado->unsetRelation('technician');
        }

        self::$hidratados = null;

        if ($user !== null) {
            Cache::forget('user-context:v3:'.self::version().':'.$user->id);
            Cache::forget('user-context:company:v3:'.self::version().':'.$user->id);
        }

        if (app()->runningUnitTests()) {
            return;
        }

        Cache::increment(self::VERSION_KEY);
    }

    /** @return array{roles: array, permissions: array<int, string>, company: ?array, plan: mixed, technician: ?array} */
    private static function data(User $user): array
    {
        if (app()->runningUnitTests()) {
            return self::consult($user);
        }

        $key = 'user-context:v3:'.self::version().':'.$user->id;
        $data = Cache::remember($key, now()->addSeconds(self::TTL_SECONDS), static fn (): array => self::consult($user));

        if (! is_array($data) || ! isset($data['roles']) || ! is_array($data['roles'])) {
            Cache::forget($key);
            $data = self::consult($user);
            Cache::put($key, $data, now()->addSeconds(self::TTL_SECONDS));
        }

        return $data;
    }

    /** @return array{roles: array, permissions: array<int, string>, company: ?array, plan: mixed, technician: ?array} */
    private static function consult(User $user): array
    {
        $roles = $user->roles()->with('permissions')->get();
        $company = $user->relationLoaded('company')
            ? $user->getRelation('company')
            : Company::query()->find($user->company_id);
        $plan = $company?->plan;
        $technician = Technician::query()->anyCompany()
            ->where('user_id', $user->id)
            ->where('company_id', $user->company_id)
            ->first();

        return [
            'roles' => $roles->map(fn (Role $role): array => [
                'attributes' => $role->getAttributes(),
                'permissions' => $role->permissions->map(fn (Permission $permission): array => $permission->getAttributes())->all(),
            ])->all(),
            'permissions' => $user->isRoot()
                ? Permission::query()->pluck('slug')->all()
                : $roles->flatMap(fn (Role $role) => $role->permissions->pluck('slug'))->unique()->values()->all(),
            'company' => $company?->getAttributes(),
            'plan' => $plan instanceof Model ? $plan->getAttributes() : ($plan instanceof \BackedEnum ? $plan->value : $plan),
            'technician' => $technician?->getAttributes(),
        ];
    }

    private static function modelFromAttributes(string $class, ?array $attributes): ?Model
    {
        if ($attributes === null) {
            return null;
        }

        $model = new $class;
        $model->forceFill($attributes);
        $model->exists = true;
        $model->syncOriginal();

        return $model;
    }

    private static function track(User $user): void
    {
        self::$hidratados ??= new \WeakMap;
        self::$hidratados[$user] = true;
    }

    private static function version(): int
    {
        return (int) Cache::remember(self::VERSION_KEY, now()->addDay(), static fn (): int => 1);
    }
}
