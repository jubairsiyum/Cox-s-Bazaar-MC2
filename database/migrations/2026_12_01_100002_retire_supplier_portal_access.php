<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Suppliers no longer get logins or portal access. The Supplier role is
 * removed, logins that held only that role are deactivated, supplier profiles
 * are unlinked from them, and the Supplier Due permissions are granted to the
 * roles that already manage purchases and supplier payments.
 */
return new class extends Migration
{
    public function up(): void
    {
        $supplierRoleId = DB::table('roles')
            ->where('name', 'Supplier')
            ->where('guard_name', 'web')
            ->value('id');

        if ($supplierRoleId !== null) {
            $formerLoginIds = DB::table('model_has_roles')
                ->where('role_id', $supplierRoleId)
                ->where('model_type', User::class)
                ->pluck('model_id');

            DB::table('model_has_roles')->where('role_id', $supplierRoleId)->delete();
            DB::table('role_has_permissions')->where('role_id', $supplierRoleId)->delete();
            DB::table('roles')->where('id', $supplierRoleId)->delete();

            $stillHoldingRoles = DB::table('model_has_roles')
                ->where('model_type', User::class)
                ->pluck('model_id');

            DB::table('users')
                ->whereIn('id', $formerLoginIds)
                ->whereNotIn('id', $stillHoldingRoles)
                ->update(['status' => 'inactive']);
        }

        DB::table('suppliers')->whereNotNull('user_id')->update(['user_id' => null]);

        $this->grantPermission('supplier-dues.view', ['purchase-invoices.view', 'purchase-invoices.manage', 'supplier-payments.view']);
        $this->grantPermission('supplier-dues.manage', ['purchase-invoices.manage', 'supplier-payments.manage']);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        DB::table('permissions')->whereIn('name', ['supplier-dues.view', 'supplier-dues.manage'])->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Create the permission and attach it to every role that already holds one
     * of the given "anchor" permissions, plus Super Admin.
     *
     * @param  array<int, string>  $anchorPermissions
     */
    private function grantPermission(string $name, array $anchorPermissions): void
    {
        $now = now();

        DB::table('permissions')->insertOrIgnore([
            'name' => $name,
            'guard_name' => 'web',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $permissionId = DB::table('permissions')->where('name', $name)->where('guard_name', 'web')->value('id');

        $roleIds = DB::table('role_has_permissions')
            ->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
            ->whereIn('permissions.name', $anchorPermissions)
            ->pluck('role_has_permissions.role_id')
            ->merge(DB::table('roles')->where('name', 'Super Admin')->pluck('id'))
            ->unique();

        foreach ($roleIds as $roleId) {
            DB::table('role_has_permissions')->insertOrIgnore([
                'permission_id' => $permissionId,
                'role_id' => $roleId,
            ]);
        }
    }
};
