<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $permissions = config('permission.table_names.permissions');
        $pivot = config('permission.table_names.role_has_permissions');

        if (! is_string($permissions) || ! is_string($pivot)) {
            return;
        }

        $ids = DB::table($permissions)
            ->where('guard_name', 'web')
            ->whereIn('name', ['customers.delete', 'locations.delete', 'equipment.delete'])
            ->pluck('id');

        if ($ids->isEmpty()) {
            return;
        }

        DB::table($pivot)->whereIn('permission_id', $ids)->delete();
        DB::table($permissions)->whereIn('id', $ids)->delete();
    }

    public function down(): void
    {
        // The granular archive and decommission permissions replace these names.
    }
};
