<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('key')->unique();
            $table->text('value');
            $table->timestamps();
        });

        Schema::create('plans', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->string('currency', 3);
            $table->unsignedInteger('price_per_seat_cents');
            $table->string('billing_interval', 20);
            $table->unsignedInteger('min_seats')->default(1);
            $table->unsignedInteger('max_seats')->nullable();
            $table->unsignedInteger('trial_days')->default(0);
            $table->unsignedInteger('grace_days')->default(0);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_public')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->json('features');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['is_active', 'is_public', 'sort_order']);
        });

        Schema::create('skill_suggestions', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('category', 80)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained('plans')->restrictOnDelete();
            $table->string('status', 20);
            $table->unsignedInteger('price_per_seat_cents_snapshot');
            $table->string('currency', 3);
            $table->string('interval', 20);
            $table->unsignedInteger('min_seats_snapshot');
            $table->unsignedInteger('max_seats_snapshot')->nullable();
            $table->unsignedInteger('seat_limit')->nullable();
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('current_period_start')->nullable();
            $table->timestamp('current_period_end')->nullable();
            $table->timestamp('grace_ends_at')->nullable();
            $table->timestamp('canceled_at')->nullable();
            $table->string('provider', 40)->nullable();
            $table->string('provider_customer_id')->nullable();
            $table->string('provider_subscription_id')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'status']);
        });

        Schema::create('subscription_events', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('subscription_id')->constrained('subscriptions')->cascadeOnDelete();
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->string('reason');
            $table->string('actor_type', 40)->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'subscription_id']);
        });

        Schema::create('technicians', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('first_name');
            $table->string('last_name');
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('employee_code', 40)->nullable();
            $table->string('status', 20);
            $table->date('hired_at')->nullable();
            $table->timestamp('deactivated_at')->nullable();
            $table->string('deactivation_reason')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['company_id', 'status']);
            $table->unique(['company_id', 'user_id']);
            $table->unique(['company_id', 'employee_code']);
        });

        Schema::create('skills', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('name');
            $table->string('slug');
            $table->string('category', 80)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['company_id', 'slug']);
            $table->index(['company_id', 'is_active']);
        });

        Schema::create('technician_skill', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('technician_id')->constrained('technicians')->cascadeOnDelete();
            $table->foreignId('skill_id')->constrained('skills')->cascadeOnDelete();
            $table->unsignedTinyInteger('proficiency');
            $table->string('certification_number')->nullable();
            $table->date('certified_at')->nullable();
            $table->date('expires_at')->nullable();
            $table->timestamps();

            $table->unique(['technician_id', 'skill_id']);
            $table->index(['company_id', 'technician_id']);
        });

        Schema::create('technician_availability_rules', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('technician_id')->constrained('technicians')->cascadeOnDelete();
            $table->unsignedTinyInteger('weekday');
            $table->time('start_time');
            $table->time('end_time');
            $table->string('timezone', 64);
            $table->date('effective_from')->nullable();
            $table->date('effective_to')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'technician_id', 'weekday'], 'tech_avail_company_tech_day_idx');
        });

        Schema::create('technician_time_off', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('technician_id')->constrained('technicians')->cascadeOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('type', 40);
            $table->string('note')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'technician_id', 'starts_at'], 'tech_time_off_company_tech_start_idx');
        });

        Schema::create('seat_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->date('captured_on');
            $table->string('kind', 20);
            $table->unsignedInteger('active_seats');
            $table->unsignedInteger('billable_seats');
            $table->timestamps();

            $table->index(['company_id', 'captured_on', 'kind']);
        });

        Schema::create('billing_invoices', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('subscription_id')->nullable()->constrained('subscriptions')->nullOnDelete();
            $table->string('number');
            $table->date('period_start');
            $table->date('period_end');
            $table->string('status', 20);
            $table->unsignedInteger('subtotal_cents');
            $table->unsignedInteger('tax_cents')->default(0);
            $table->unsignedInteger('total_cents');
            $table->unsignedInteger('seats_billed');
            $table->unsignedInteger('unit_price_cents');
            $table->timestamp('due_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->string('idempotency_key')->unique();
            $table->timestamps();

            $table->unique(['company_id', 'number']);
            $table->index(['company_id', 'status']);
        });

        Schema::create('billing_invoice_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('billing_invoice_id')->constrained('billing_invoices')->cascadeOnDelete();
            $table->string('description');
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('unit_price_cents');
            $table->unsignedInteger('amount_cents');
            $table->timestamps();

            $table->index(['company_id', 'billing_invoice_id']);
        });

        Schema::create('billing_payments', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('billing_invoice_id')->constrained('billing_invoices')->cascadeOnDelete();
            $table->unsignedInteger('amount_cents');
            $table->string('method', 40);
            $table->string('reference')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('provider', 40)->nullable();
            $table->timestamps();

            $table->index(['company_id', 'billing_invoice_id']);
        });

        Schema::table('roles', function (Blueprint $table): void {
            $table->boolean('is_billable')->default(false);
            $table->unsignedSmallInteger('rank')->default(100);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->unsignedInteger('session_version')->default(0);
        });

        $now = now();
        DB::table('plans')->insert([
            'ulid' => (string) Str::ulid(),
            'name' => 'Foundation',
            'slug' => 'foundation',
            'description' => 'Seat-based workspace for a commercial HVAC shop.',
            'currency' => 'USD',
            'price_per_seat_cents' => 4900,
            'billing_interval' => 'monthly',
            'min_seats' => 1,
            'max_seats' => null,
            'trial_days' => 14,
            'grace_days' => 7,
            'is_active' => true,
            'is_public' => true,
            'sort_order' => 1,
            'features' => json_encode(['customers', 'dispatch', 'billing']),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('platform_settings')->insert([
            ['key' => 'billing.default_plan_slug', 'value' => 'foundation', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'billing.seat_source', 'value' => 'technicians', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'billing.trial_warning_days', 'value' => '3', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'billing.invoice_due_days', 'value' => '14', 'created_at' => $now, 'updated_at' => $now],
        ]);

        $suggestions = [
            ['Rooftop units', 'rtu', 'Equipment'],
            ['Split systems', 'split-systems', 'Equipment'],
            ['Refrigerant handling', 'refrigerant-handling', 'Compliance'],
            ['EPA 608', 'epa-608', 'Compliance'],
            ['Boilers', 'boilers', 'Equipment'],
            ['Controls', 'controls', 'Controls'],
        ];

        foreach ($suggestions as [$name, $slug, $category]) {
            DB::table('skill_suggestions')->insert([
                'name' => $name,
                'slug' => $slug,
                'category' => $category,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        DB::table('roles')->where('name', 'admin')->update(['rank' => 10, 'is_billable' => false]);
        DB::table('roles')->where('name', 'dispatcher')->update(['rank' => 20, 'is_billable' => false]);
        DB::table('roles')->where('name', 'technician')->update(['rank' => 30, 'is_billable' => true]);
        DB::table('roles')->where('name', 'accountant')->update(['rank' => 30, 'is_billable' => false]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('session_version');
        });

        Schema::table('roles', function (Blueprint $table): void {
            $table->dropColumn(['is_billable', 'rank']);
        });

        Schema::dropIfExists('billing_payments');
        Schema::dropIfExists('billing_invoice_items');
        Schema::dropIfExists('billing_invoices');
        Schema::dropIfExists('seat_snapshots');
        Schema::dropIfExists('technician_time_off');
        Schema::dropIfExists('technician_availability_rules');
        Schema::dropIfExists('technician_skill');
        Schema::dropIfExists('skills');
        Schema::dropIfExists('technicians');
        Schema::dropIfExists('subscription_events');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('skill_suggestions');
        Schema::dropIfExists('plans');
        Schema::dropIfExists('platform_settings');
    }
};
