<?php

declare(strict_types=1);

use App\Support\Settings\SettingCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('company_settings')) {
            return;
        }

        foreach (DB::table('companies')->pluck('id') as $companyId) {
            if (! is_numeric($companyId)) {
                continue;
            }

            foreach (SettingCatalog::all() as $key => $definition) {
                $row = DB::table('company_settings')->where('company_id', $companyId)->where('key', $key)->first();

                if ($row === null) {
                    continue;
                }

                $decoded = json_decode((string) $row->value, true);
                $wrap = $definition['wrap'] ?? null;
                $current = is_string($wrap) && is_array($decoded) && array_key_exists($wrap, $decoded)
                    ? $decoded[$wrap]
                    : $decoded;

                if ($current == $definition['default']) {
                    DB::table('company_settings')->where('id', $row->id)->delete();
                }
            }

            Cache::forget('company:'.$companyId.':settings');
        }
    }

    public function down(): void
    {
        // Removed rows were copies of the code default. SettingsResolver still returns that default.
    }
};
