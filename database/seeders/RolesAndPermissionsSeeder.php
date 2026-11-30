<?php

namespace Database\Seeders;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Données de référence (pas des données de démonstration) : rôles système et permissions.
 *
 * Étape D (M3) : les rôles se modifient depuis l'interface, ce seeder ne les écrase donc plus.
 * - une permission nouvellement ajoutée au code est donnée aux rôles système qui l'ont dans leur matrice ;
 * - un rôle système absent est créé avec sa matrice ;
 * - le libellé, la description et la portée des rôles système sont remis à jour ;
 * - les rôles aux droits verrouillés (Super Administrateur, Administrateur de compagnie) reçoivent toujours leur matrice.
 * Rejouable sans effet sur les rôles modifiés depuis l'interface.
 */
class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $created = [];
        foreach (PermissionName::cases() as $permission) {
            if (Permission::query()->where('name', $permission->value)->where('guard_name', 'web')->doesntExist()) {
                $created[] = $permission;
            }
            Permission::findOrCreate($permission->value, 'web');
        }

        foreach (RoleName::cases() as $roleName) {
            $isNew = Role::query()->where('name', $roleName->value)->where('guard_name', 'web')->doesntExist();
            $role = Role::findOrCreate($roleName->value, 'web');

            $role->forceFill([
                'label' => $roleName->label(),
                'description' => $roleName->description(),
                'is_system' => true,
                'scope' => $roleName->scope(),
            ])->save();

            $matrix = array_map(fn (PermissionName $p) => $p->value, $roleName->permissions());

            if ($isNew || $roleName->hasLockedPermissions()) {
                $role->syncPermissions($matrix);
            } else {
                // Rôle existant, peut-être modifié depuis l'interface : seules les permissions nouvelles sont ajoutées.
                $additions = array_values(array_filter(
                    $created,
                    fn (PermissionName $p) => in_array($p->value, $matrix, true),
                ));
                if ($additions !== []) {
                    $role->givePermissionTo(array_map(fn (PermissionName $p) => $p->value, $additions));
                }
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
