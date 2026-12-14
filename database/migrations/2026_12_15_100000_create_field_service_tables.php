<?php

declare(strict_types=1);

use App\Services\Operations\FieldCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->ensureUnique('technicians', 'technicians_company_id_uniq', ['company_id', 'id']);
        $this->ensureUnique('users', 'users_company_id_uniq', ['company_id', 'id']);

        $this->make('work_order_types', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('name');
            $table->string('slug', 80);
            $table->string('history_event_type', 40);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['company_id', 'slug']);
            $table->unique(['company_id', 'id']);
            $table->index(['company_id', 'is_active']);
        });

        $this->make('work_order_priorities', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('name');
            $table->string('slug', 80);
            $table->unsignedSmallInteger('rank')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['company_id', 'slug']);
            $table->unique(['company_id', 'id']);
            $table->index(['company_id', 'rank']);
        });

        $this->make('labor_rates', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('name');
            $table->unsignedInteger('hourly_rate_cents');
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['company_id', 'id']);
            $table->index(['company_id', 'is_default']);
        });

        $this->make('recommended_actions', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('name');
            $table->string('slug', 80);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'slug']);
            $table->unique(['company_id', 'id']);
        });

        $this->make('checklist_templates', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('name');
            $table->string('slug', 80);
            $table->foreignId('work_order_type_id')->nullable();
            $table->foreignId('equipment_type_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['company_id', 'slug']);
            $table->unique(['company_id', 'id']);
            $table->index(['company_id', 'work_order_type_id']);
            $table->index(['company_id', 'equipment_type_id']);
        });

        $this->addForeign('checklist_templates', 'checklist_templates_type_fk', function (Blueprint $table): void {
            $table->foreign(['company_id', 'work_order_type_id'], 'checklist_templates_type_fk')
                ->references(['company_id', 'id'])->on('work_order_types')->restrictOnDelete();
            $table->foreign(['company_id', 'equipment_type_id'], 'checklist_templates_equipment_fk')
                ->references(['company_id', 'id'])->on('equipment_types')->restrictOnDelete();
        });

        $this->make('checklist_template_items', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('checklist_template_id');
            $table->string('label');
            $table->string('item_type', 40);
            $table->boolean('is_required')->default(false);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
            $table->unique(['company_id', 'id']);
            $table->index(['company_id', 'checklist_template_id', 'sort'], 'checklist_items_sort_idx');
            $table->foreign(['company_id', 'checklist_template_id'], 'checklist_items_template_fk')
                ->references(['company_id', 'id'])->on('checklist_templates')->restrictOnDelete();
        });

        $this->make('work_orders', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('number', 20);
            $table->foreignId('customer_id');
            $table->foreignId('location_id');
            $table->foreignId('equipment_id')->nullable();
            $table->foreignId('work_order_type_id');
            $table->foreignId('work_order_priority_id');
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('status', 20);
            $table->dateTime('scheduled_start_at')->nullable();
            $table->dateTime('scheduled_end_at')->nullable();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->text('completion_summary')->nullable();
            $table->boolean('failure_found')->default(false);
            $table->string('recommended_next_action', 40)->nullable();
            $table->string('source', 20)->default('manual');
            $table->string('source_type', 40)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->foreignId('created_by')->nullable();
            $table->string('cancel_reason')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['company_id', 'id']);
            $table->unique(['company_id', 'number']);
            $table->index(['company_id', 'status']);
            $table->index(['company_id', 'scheduled_start_at']);
            $table->index(['company_id', 'customer_id']);
            $table->unique(['company_id', 'source_type', 'source_id'], 'work_orders_source_uniq');
            $table->foreign(['company_id', 'customer_id'], 'work_orders_customer_fk')
                ->references(['company_id', 'id'])->on('customers')->restrictOnDelete();
            $table->foreign(['company_id', 'customer_id', 'location_id'], 'work_orders_location_fk')
                ->references(['company_id', 'customer_id', 'id'])->on('locations')->restrictOnDelete();
            $table->foreign(['company_id', 'equipment_id'], 'work_orders_equipment_fk')
                ->references(['company_id', 'id'])->on('equipment')->restrictOnDelete();
            $table->foreign(['company_id', 'work_order_type_id'], 'work_orders_type_fk')
                ->references(['company_id', 'id'])->on('work_order_types')->restrictOnDelete();
            $table->foreign(['company_id', 'work_order_priority_id'], 'work_orders_priority_fk')
                ->references(['company_id', 'id'])->on('work_order_priorities')->restrictOnDelete();
            $table->foreign(['company_id', 'created_by'], 'work_orders_created_by_fk')
                ->references(['company_id', 'id'])->on('users')->restrictOnDelete();
        });

        $this->make('work_order_equipment', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('work_order_id');
            $table->foreignId('equipment_id');
            $table->timestamps();
            $table->unique(['company_id', 'work_order_id', 'equipment_id'], 'work_order_equipment_uniq');
            $table->index(['company_id', 'equipment_id']);
            $table->foreign(['company_id', 'work_order_id'], 'work_order_equipment_order_fk')
                ->references(['company_id', 'id'])->on('work_orders')->restrictOnDelete();
            $table->foreign(['company_id', 'equipment_id'], 'work_order_equipment_unit_fk')
                ->references(['company_id', 'id'])->on('equipment')->restrictOnDelete();
        });

        $this->make('work_order_technicians', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('work_order_id');
            $table->foreignId('technician_id');
            $table->boolean('is_primary')->default(false);
            $table->timestamps();
            $table->unique(['company_id', 'work_order_id', 'technician_id'], 'work_order_technicians_uniq');
            $table->index(['company_id', 'technician_id']);
            $table->foreign(['company_id', 'work_order_id'], 'work_order_technicians_order_fk')
                ->references(['company_id', 'id'])->on('work_orders')->restrictOnDelete();
            $table->foreign(['company_id', 'technician_id'], 'work_order_technicians_tech_fk')
                ->references(['company_id', 'id'])->on('technicians')->restrictOnDelete();
        });

        $this->make('work_order_status_events', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('work_order_id');
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->string('reason')->nullable();
            $table->foreignId('actor_id')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['company_id', 'work_order_id', 'id'], 'work_order_status_events_idx');
            $table->foreign(['company_id', 'work_order_id'], 'work_order_status_events_order_fk')
                ->references(['company_id', 'id'])->on('work_orders')->restrictOnDelete();
            $table->foreign(['company_id', 'actor_id'], 'work_order_status_events_actor_fk')
                ->references(['company_id', 'id'])->on('users')->restrictOnDelete();
        });
        $this->appendOnly('work_order_status_events');

        $this->make('work_order_notes', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('work_order_id');
            $table->foreignId('user_id')->nullable();
            $table->text('body');
            $table->string('visibility', 20);
            $table->char('client_uuid', 36)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['company_id', 'client_uuid']);
            $table->index(['company_id', 'work_order_id', 'id']);
            $table->foreign(['company_id', 'work_order_id'], 'work_order_notes_order_fk')
                ->references(['company_id', 'id'])->on('work_orders')->restrictOnDelete();
            $table->foreign(['company_id', 'user_id'], 'work_order_notes_user_fk')
                ->references(['company_id', 'id'])->on('users')->restrictOnDelete();
        });
        $this->appendOnly('work_order_notes');

        $this->make('work_order_labor_entries', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('work_order_id');
            $table->foreignId('technician_id');
            $table->dateTime('started_at')->nullable();
            $table->dateTime('ended_at')->nullable();
            $table->unsignedInteger('minutes');
            $table->unsignedInteger('hourly_rate_cents');
            $table->boolean('billable')->default(true);
            $table->string('description')->nullable();
            $table->char('client_uuid', 36)->nullable();
            $table->unsignedBigInteger('adjustment_of_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['company_id', 'client_uuid']);
            $table->index(['company_id', 'work_order_id']);
            $table->foreign(['company_id', 'work_order_id'], 'work_order_labor_order_fk')
                ->references(['company_id', 'id'])->on('work_orders')->restrictOnDelete();
            $table->foreign(['company_id', 'technician_id'], 'work_order_labor_tech_fk')
                ->references(['company_id', 'id'])->on('technicians')->restrictOnDelete();
        });

        $this->make('work_order_material_entries', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('work_order_id');
            $table->string('description');
            $table->string('sku', 80)->nullable();
            $table->decimal('quantity', 12, 3);
            $table->unsignedInteger('unit_cost_cents');
            $table->unsignedInteger('unit_price_cents');
            $table->unsignedInteger('markup_bps')->default(0);
            $table->boolean('billable')->default(true);
            $table->boolean('taxable')->default(false);
            $table->char('client_uuid', 36)->nullable();
            $table->unsignedBigInteger('adjustment_of_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['company_id', 'client_uuid']);
            $table->index(['company_id', 'work_order_id']);
            $table->foreign(['company_id', 'work_order_id'], 'work_order_material_order_fk')
                ->references(['company_id', 'id'])->on('work_orders')->restrictOnDelete();
        });

        $this->make('work_order_checklists', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('work_order_id');
            $table->string('name');
            $table->foreignId('source_template_id')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'id']);
            $table->index(['company_id', 'work_order_id']);
            $table->foreign(['company_id', 'work_order_id'], 'work_order_checklists_order_fk')
                ->references(['company_id', 'id'])->on('work_orders')->restrictOnDelete();
        });

        $this->make('work_order_checklist_items', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('work_order_checklist_id');
            $table->string('label');
            $table->string('item_type', 40);
            $table->boolean('is_required')->default(false);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->text('value_text')->nullable();
            $table->decimal('value_number', 12, 3)->nullable();
            $table->boolean('value_check')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->foreignId('completed_by')->nullable();
            $table->string('signer_name')->nullable();
            $table->dateTime('signed_at')->nullable();
            $table->char('client_uuid', 36)->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'client_uuid']);
            $table->unique(['company_id', 'id']);
            $table->index(['company_id', 'work_order_checklist_id', 'sort'], 'work_order_checklist_items_sort_idx');
            $table->foreign(['company_id', 'work_order_checklist_id'], 'work_order_checklist_items_list_fk')
                ->references(['company_id', 'id'])->on('work_order_checklists')->restrictOnDelete();
            $table->foreign(['company_id', 'completed_by'], 'work_order_checklist_items_user_fk')
                ->references(['company_id', 'id'])->on('users')->restrictOnDelete();
        });

        $this->make('work_order_files', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('work_order_id');
            $table->foreignId('checklist_item_id')->nullable();
            $table->string('kind', 20);
            $table->string('original_name');
            $table->string('stored_path');
            $table->string('mime', 120);
            $table->unsignedInteger('size_bytes');
            $table->string('sha256', 64);
            $table->string('signer_name')->nullable();
            $table->dateTime('signed_at')->nullable();
            $table->foreignId('uploaded_by')->nullable();
            $table->char('client_uuid', 36)->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['company_id', 'client_uuid']);
            $table->index(['company_id', 'work_order_id']);
            $table->foreign(['company_id', 'work_order_id'], 'work_order_files_order_fk')
                ->references(['company_id', 'id'])->on('work_orders')->restrictOnDelete();
            $table->foreign(['company_id', 'checklist_item_id'], 'work_order_files_item_fk')
                ->references(['company_id', 'id'])->on('work_order_checklist_items')->restrictOnDelete();
            $table->foreign(['company_id', 'uploaded_by'], 'work_order_files_user_fk')
                ->references(['company_id', 'id'])->on('users')->restrictOnDelete();
        });

        $this->make('quotes', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('number', 20);
            $table->foreignId('customer_id');
            $table->foreignId('location_id')->nullable();
            $table->foreignId('work_order_id')->nullable();
            $table->string('status', 20);
            $table->date('valid_until')->nullable();
            $table->unsignedInteger('subtotal_cents')->default(0);
            $table->unsignedInteger('tax_cents')->default(0);
            $table->unsignedInteger('total_cents')->default(0);
            $table->string('currency', 3);
            $table->dateTime('accepted_at')->nullable();
            $table->string('accepted_by_name')->nullable();
            $table->string('accepted_ip_hash', 64)->nullable();
            $table->string('public_token_hash', 64)->nullable();
            $table->dateTime('public_token_expires_at')->nullable();
            $table->dateTime('sent_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['company_id', 'id']);
            $table->unique(['company_id', 'number']);
            $table->unique('public_token_hash');
            $table->index(['company_id', 'status']);
            $table->foreign(['company_id', 'customer_id'], 'quotes_customer_fk')
                ->references(['company_id', 'id'])->on('customers')->restrictOnDelete();
            $table->foreign(['company_id', 'work_order_id'], 'quotes_order_fk')
                ->references(['company_id', 'id'])->on('work_orders')->restrictOnDelete();
        });

        $this->make('quote_items', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('quote_id');
            $table->string('description');
            $table->decimal('quantity', 12, 3);
            $table->unsignedInteger('unit_price_cents');
            $table->unsignedInteger('line_total_cents');
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
            $table->index(['company_id', 'quote_id', 'sort']);
            $table->foreign(['company_id', 'quote_id'], 'quote_items_quote_fk')
                ->references(['company_id', 'id'])->on('quotes')->restrictOnDelete();
        });

        $this->make('service_invoices', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('number', 20);
            $table->string('invoice_type', 20)->default('service');
            $table->foreignId('customer_id');
            $table->foreignId('work_order_id')->nullable();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->string('status', 20);
            $table->dateTime('issued_at')->nullable();
            $table->date('due_at')->nullable();
            $table->unsignedInteger('subtotal_cents')->default(0);
            $table->unsignedInteger('tax_cents')->default(0);
            $table->unsignedInteger('total_cents')->default(0);
            $table->unsignedInteger('amount_paid_cents')->default(0);
            $table->string('currency', 3);
            $table->string('billing_name')->nullable();
            $table->string('billing_line_1')->nullable();
            $table->string('billing_city')->nullable();
            $table->string('billing_region')->nullable();
            $table->string('billing_postal_code', 20)->nullable();
            $table->string('billing_country', 2)->nullable();
            $table->string('void_reason')->nullable();
            $table->string('pdf_path')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['company_id', 'id']);
            $table->unique(['company_id', 'number']);
            $table->index(['company_id', 'status']);
            $table->index(['company_id', 'customer_id']);
            $table->foreign(['company_id', 'customer_id'], 'service_invoices_customer_fk')
                ->references(['company_id', 'id'])->on('customers')->restrictOnDelete();
            $table->foreign(['company_id', 'work_order_id'], 'service_invoices_order_fk')
                ->references(['company_id', 'id'])->on('work_orders')->restrictOnDelete();
        });

        $this->make('service_invoice_items', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('service_invoice_id');
            $table->string('description');
            $table->decimal('quantity', 12, 3);
            $table->unsignedInteger('unit_price_cents');
            $table->unsignedInteger('line_total_cents');
            $table->unsignedSmallInteger('sort')->default(0);
            $table->unsignedBigInteger('milestone_id')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'service_invoice_id', 'sort'], 'service_invoice_items_sort_idx');
            $table->foreign(['company_id', 'service_invoice_id'], 'service_invoice_items_invoice_fk')
                ->references(['company_id', 'id'])->on('service_invoices')->restrictOnDelete();
        });

        $this->make('service_payments', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('service_invoice_id');
            $table->unsignedInteger('amount_cents');
            $table->string('method', 40);
            $table->string('reference')->nullable();
            $table->foreignId('recorded_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['company_id', 'service_invoice_id']);
            $table->foreign(['company_id', 'service_invoice_id'], 'service_payments_invoice_fk')
                ->references(['company_id', 'id'])->on('service_invoices')->restrictOnDelete();
            $table->foreign(['company_id', 'recorded_by'], 'service_payments_user_fk')
                ->references(['company_id', 'id'])->on('users')->restrictOnDelete();
        });

        $this->make('notification_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('dedupe_key', 190);
            $table->string('channel', 20);
            $table->string('status', 20);
            $table->text('error')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['company_id', 'dedupe_key']);
            $table->index(['company_id', 'status']);
        });

        $catalog = app(FieldCatalog::class);
        $catalog->seedPlatform();

        foreach (DB::table('companies')->orderBy('id')->pluck('id') as $companyId) {
            $catalog->seedWorkOrders((int) $companyId);
            $catalog->seedSettings((int) $companyId);
        }
    }

    public function down(): void
    {
        foreach ([
            'work_order_status_events',
            'work_order_notes',
        ] as $table) {
            DB::unprepared('drop trigger if exists '.$table.'_no_update');
            DB::unprepared('drop trigger if exists '.$table.'_no_delete');
        }

        foreach ([
            'notification_logs',
            'service_payments',
            'service_invoice_items',
            'service_invoices',
            'quote_items',
            'quotes',
            'work_order_files',
            'work_order_checklist_items',
            'work_order_checklists',
            'work_order_material_entries',
            'work_order_labor_entries',
            'work_order_notes',
            'work_order_status_events',
            'work_order_technicians',
            'work_order_equipment',
            'work_orders',
            'checklist_template_items',
            'checklist_templates',
            'recommended_actions',
            'labor_rates',
            'work_order_priorities',
            'work_order_types',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }

    /**
     * @param  list<string>  $columns
     */
    private function make(string $table, Closure $definition): void
    {
        if (Schema::hasTable($table)) {
            return;
        }

        Schema::create($table, $definition);
    }

    private function addForeign(string $table, string $name, Closure $definition): void
    {
        foreach (Schema::getForeignKeys($table) as $foreign) {
            if (($foreign['name'] ?? '') === $name) {
                return;
            }
        }

        Schema::table($table, $definition);
    }

    /**
     * @param  list<string>  $columns
     */
    private function ensureUnique(string $table, string $name, array $columns): void
    {
        foreach (Schema::getIndexes($table) as $index) {
            if (($index['name'] ?? '') === $name) {
                return;
            }
        }

        Schema::table($table, function (Blueprint $blueprint) use ($columns, $name): void {
            $blueprint->unique($columns, $name);
        });
    }

    private function appendOnly(string $table): void
    {
        $update = $table.'_no_update';
        $delete = $table.'_no_delete';
        DB::unprepared('drop trigger if exists '.$update);
        DB::unprepared('drop trigger if exists '.$delete);

        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            DB::unprepared('create trigger '.$update.' before update on '.$table." begin select raise(abort, 'append-only'); end");
            DB::unprepared('create trigger '.$delete.' before delete on '.$table." begin select raise(abort, 'append-only'); end");

            return;
        }

        DB::unprepared('create trigger '.$update.' before update on '.$table." for each row signal sqlstate '45000' set message_text = 'append-only'");
        DB::unprepared('create trigger '.$delete.' before delete on '.$table." for each row signal sqlstate '45000' set message_text = 'append-only'");
    }
};
