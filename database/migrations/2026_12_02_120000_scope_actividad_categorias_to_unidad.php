<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private array $permissions = [
        'ver catalogos actividades',
        'crear catalogos actividades',
        'editar catalogos actividades',
        'eliminar catalogos actividades',
    ];

    public function up(): void
    {
        if (!Schema::hasColumn('actividad_categorias', 'unidad_id')) {
            Schema::table('actividad_categorias', function (Blueprint $table) {
                $table->foreignId('unidad_id')
                    ->nullable()
                    ->after('id')
                    ->constrained('unidades')
                    ->nullOnDelete();
            });
        }

        if (!Schema::hasTable('permissions') || !Schema::hasTable('roles') || !Schema::hasTable('role_has_permissions')) {
            return;
        }

        foreach ($this->permissions as $permission) {
            DB::table('permissions')->updateOrInsert(
                ['name' => $permission, 'guard_name' => 'web'],
                ['updated_at' => now(), 'created_at' => now()]
            );
        }

        $permissionIds = DB::table('permissions')
            ->where('guard_name', 'web')
            ->whereIn('name', $this->permissions)
            ->pluck('id');
        $roleIds = DB::table('roles')
            ->where('guard_name', 'web')
            ->whereIn('name', ['Superadmin', 'Administrador'])
            ->pluck('id');

        foreach ($roleIds as $roleId) {
            foreach ($permissionIds as $permissionId) {
                DB::table('role_has_permissions')->updateOrInsert([
                    'permission_id' => $permissionId,
                    'role_id' => $roleId,
                ]);
            }
        }

        if (app()->bound(\Spatie\Permission\PermissionRegistrar::class)) {
            app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('actividad_categorias', 'unidad_id')) {
            Schema::table('actividad_categorias', function (Blueprint $table) {
                $table->dropConstrainedForeignId('unidad_id');
            });
        }
    }
};
