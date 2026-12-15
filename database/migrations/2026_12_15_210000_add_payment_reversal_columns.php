<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_payments', function (Blueprint $table): void {
            $table->timestamp('reversed_at')->nullable()->after('recorded_by');
            $table->string('reverse_reason')->nullable()->after('reversed_at');
            $table->foreignId('reversed_by')->nullable()->after('reverse_reason');
            $table->foreign(['company_id', 'reversed_by'], 'service_payments_reversed_fk')
                ->references(['company_id', 'id'])->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('service_payments', function (Blueprint $table): void {
            $table->dropForeign('service_payments_reversed_fk');
            $table->dropColumn(['reversed_at', 'reverse_reason', 'reversed_by']);
        });
    }
};
