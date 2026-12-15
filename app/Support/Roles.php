<?php

namespace App\Support;

use App\Models\Company;
use App\Models\Role;
use Illuminate\Support\Facades\DB;

/**
 * Papéis de sistema de uma empresa. Os papéis são por tenant, então semear uma
 * empresa nova — a real ou a de demonstração — precisa do mesmo conjunto, com as
 * mesmas permissões do catálogo. Um método só evita que dois seeders divirjam.
 */
class Roles
{
    public const SLUGS = ['administrator', 'supervisor', 'employee', 'technician', 'client'];

    /**
     * Rótulo em português de cada papel. `Str::headline($slug)` desenhava
     * "Administrator" e "Employee" numa interface em português.
     *
     * @var array<string, string>
     */
    public const LABELS = [
        'administrator' => 'Administrador',
        'supervisor' => 'Supervisor / Gestor',
        'employee' => 'Funcionário',
        'technician' => 'Técnico',
        'client' => 'Cliente',
    ];

    /** @param array<string, int> $permissions slug de permissão => id @return array<string, Role> */
    public static function provision(Company $company, array $permissions): array
    {
        $existentes = Role::query()
            ->where('company_id', $company->id)
            ->whereIn('slug', self::SLUGS)
            ->get()
            ->keyBy('slug');

        $criados = [];
        $pivotsNovos = [];

        foreach (self::SLUGS as $slug) {
            $existente = $existentes->get($slug);
            $novo = $existente === null;

            $role = $existente ?? new Role(['company_id' => $company->id, 'slug' => $slug]);
            $role->name = self::LABELS[$slug];
            $role->is_system = true;
            $role->save();

            $concedidas = PermissionCatalog::byRole($slug);
            $ids = $concedidas === ['*']
                ? array_values($permissions)
                : array_values(array_intersect_key($permissions, array_flip($concedidas)));

            if ($novo) {
                foreach ($ids as $permissionId) {
                    $pivotsNovos[] = [
                        'permission_id' => $permissionId,
                        'role_id' => $role->id,
                    ];
                }
            } else {
                $role->permissions()->sync($ids);
            }

            $criados[$slug] = $role;
        }

        if ($pivotsNovos !== []) {
            DB::table('permission_role')->insert($pivotsNovos);
        }

        UserContext::invalidate();

        return $criados;
    }
}
