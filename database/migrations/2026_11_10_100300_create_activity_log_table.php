<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $connection = config('activitylog.database_connection');
        $tableName = config('activitylog.table_name');

        Schema::connection(is_string($connection) ? $connection : null)->create(
            is_string($tableName) ? $tableName : 'activity_log',
            function (Blueprint $table): void {
                $table->bigIncrements('id');
                $table->string('log_name')->nullable()->index();
                $table->text('description');
                $table->nullableMorphs('subject', 'subject');
                $table->nullableMorphs('causer', 'causer');
                $table->string('event')->nullable()->index();
                $table->unsignedBigInteger('company_id')->nullable()->index();
                $table->json('properties')->nullable();
                $table->uuid('batch_uuid')->nullable();
                $table->timestamps();
                $table->index('created_at');
            },
        );
    }

    public function down(): void
    {
        $connection = config('activitylog.database_connection');
        $tableName = config('activitylog.table_name');

        Schema::connection(is_string($connection) ? $connection : null)->dropIfExists(
            is_string($tableName) ? $tableName : 'activity_log',
        );
    }
};
