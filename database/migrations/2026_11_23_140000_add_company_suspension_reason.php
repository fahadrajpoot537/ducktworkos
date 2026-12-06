<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $table->string('suspension_reason', 20)->nullable()->after('status');
            $table->dateTime('suspended_at')->nullable()->after('suspension_reason');
        });

        $now = now();

        DB::table('companies')->where('status', 'suspended')->update([
            'suspension_reason' => 'manual',
            'suspended_at' => $now,
        ]);

        $billingCompanyIds = DB::table('subscriptions')->where('status', 'suspended')->pluck('company_id');

        if ($billingCompanyIds->isNotEmpty()) {
            DB::table('companies')
                ->whereIn('id', $billingCompanyIds)
                ->where('status', 'suspended')
                ->update(['suspension_reason' => 'billing']);
        }

        DB::table('platform_settings')->insertOrIgnore([
            'key' => 'support.email',
            'value' => 'sales@ductworkos.com',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $table->dropColumn(['suspension_reason', 'suspended_at']);
        });

        DB::table('platform_settings')->where('key', 'support.email')->delete();
    }
};
