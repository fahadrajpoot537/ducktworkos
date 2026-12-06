<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $teams = config('permission.teams');
        $tableNames = config('permission.table_names');
        $columnNames = config('permission.column_names');

        if (! is_array($tableNames) || ! is_array($columnNames)) {
            throw new RuntimeException('Permission config is not loaded.');
        }

        $pivotRole = $columnNames['role_pivot_key'] ?? 'role_id';
        $pivotPermission = $columnNames['permission_pivot_key'] ?? 'permission_id';
        $teamKey = $columnNames['team_foreign_key'] ?? 'company_id';
        $modelKey = $columnNames['model_morph_key'] ?? 'model_id';

        Schema::create((string) $tableNames['permissions'], static function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();
            $table->unique(['name', 'guard_name']);
        });

        Schema::create((string) $tableNames['roles'], static function (Blueprint $table) use ($teams, $teamKey): void {
            $table->bigIncrements('id');

            if ($teams) {
                $table->unsignedBigInteger($teamKey)->nullable();
                $table->foreign($teamKey)->references('id')->on('companies')->nullOnDelete();
            }

            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();

            if ($teams) {
                $table->unique([$teamKey, 'name', 'guard_name']);
            } else {
                $table->unique(['name', 'guard_name']);
            }
        });

        Schema::create((string) $tableNames['model_has_permissions'], static function (Blueprint $table) use ($tableNames, $pivotPermission, $teams, $teamKey, $modelKey): void {
            $table->unsignedBigInteger($pivotPermission);
            $table->string('model_type');
            $table->unsignedBigInteger($modelKey);
            $table->index([$modelKey, 'model_type'], 'model_has_permissions_model_id_model_type_index');
            $table->foreign($pivotPermission)->references('id')->on((string) $tableNames['permissions'])->cascadeOnDelete();

            if ($teams) {
                $table->unsignedBigInteger($teamKey);
                $table->index($teamKey, 'model_has_permissions_team_foreign_key_index');
                $table->primary(
                    [$teamKey, $pivotPermission, $modelKey, 'model_type'],
                    'model_has_permissions_permission_model_type_primary',
                );
            } else {
                $table->primary(
                    [$pivotPermission, $modelKey, 'model_type'],
                    'model_has_permissions_permission_model_type_primary',
                );
            }
        });

        Schema::create((string) $tableNames['model_has_roles'], static function (Blueprint $table) use ($tableNames, $pivotRole, $teams, $teamKey, $modelKey): void {
            $table->unsignedBigInteger($pivotRole);
            $table->string('model_type');
            $table->unsignedBigInteger($modelKey);
            $table->index([$modelKey, 'model_type'], 'model_has_roles_model_id_model_type_index');
            $table->foreign($pivotRole)->references('id')->on((string) $tableNames['roles'])->cascadeOnDelete();

            if ($teams) {
                $table->unsignedBigInteger($teamKey);
                $table->foreign($teamKey)->references('id')->on('companies')->cascadeOnDelete();
                $table->index($teamKey, 'model_has_roles_team_foreign_key_index');
                $table->primary(
                    [$teamKey, $pivotRole, $modelKey, 'model_type'],
                    'model_has_roles_role_model_type_primary',
                );
            } else {
                $table->primary(
                    [$pivotRole, $modelKey, 'model_type'],
                    'model_has_roles_role_model_type_primary',
                );
            }
        });

        Schema::create((string) $tableNames['role_has_permissions'], static function (Blueprint $table) use ($tableNames, $pivotRole, $pivotPermission): void {
            $table->unsignedBigInteger($pivotPermission);
            $table->unsignedBigInteger($pivotRole);
            $table->foreign($pivotPermission)->references('id')->on((string) $tableNames['permissions'])->cascadeOnDelete();
            $table->foreign($pivotRole)->references('id')->on((string) $tableNames['roles'])->cascadeOnDelete();
            $table->primary([$pivotPermission, $pivotRole], 'role_has_permissions_permission_id_role_id_primary');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('role_has_permissions');
        Schema::dropIfExists('model_has_roles');
        Schema::dropIfExists('model_has_permissions');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('permissions');
    }
};
