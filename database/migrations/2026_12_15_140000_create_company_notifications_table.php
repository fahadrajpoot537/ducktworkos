<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_notifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('event_key');
            $table->string('kind', 40);
            $table->string('recipient')->nullable();
            $table->string('status', 20);
            $table->string('error', 500)->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'event_key']);
            $table->index(['company_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_notifications');
    }
};
