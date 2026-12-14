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
        Schema::create('agreement_templates', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('name');
            $table->string('slug', 80);
            $table->foreignId('equipment_type_id')->nullable();
            $table->string('cadence', 20);
            $table->unsignedSmallInteger('interval_months');
            $table->unsignedSmallInteger('visits_per_year');
            $table->decimal('included_labor_hours', 8, 2)->default(0);
            $table->unsignedInteger('materials_cap_cents')->default(0);
            $table->text('exclusions')->nullable();
            $table->unsignedSmallInteger('sla_response_hours')->nullable();
            $table->foreignId('checklist_template_id')->nullable();
            $table->unsignedInteger('default_price_cents')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['company_id', 'slug']);
            $table->unique(['company_id', 'id']);
            $table->index(['company_id', 'equipment_type_id']);
            $table->foreign(['company_id', 'equipment_type_id'], 'agreement_templates_type_fk')
                ->references(['company_id', 'id'])->on('equipment_types')->restrictOnDelete();
            $table->foreign(['company_id', 'checklist_template_id'], 'agreement_templates_checklist_fk')
                ->references(['company_id', 'id'])->on('checklist_templates')->restrictOnDelete();
        });

        Schema::create('service_agreements', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('number', 20);
            $table->foreignId('customer_id');
            $table->foreignId('template_id')->nullable();
            $table->string('status', 20);
            $table->date('start_date');
            $table->date('end_date');
            $table->date('renewal_date')->nullable();
            $table->boolean('auto_renew')->default(false);
            $table->unsignedInteger('arr_cents')->default(0);
            $table->string('billing_frequency', 20);
            $table->decimal('included_labor_hours', 8, 2)->default(0);
            $table->unsignedInteger('materials_cap_cents')->default(0);
            $table->text('exclusions')->nullable();
            $table->unsignedSmallInteger('sla_response_hours')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('renewed_from_agreement_id')->nullable();
            $table->string('lost_reason')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['company_id', 'id']);
            $table->unique(['company_id', 'number']);
            $table->index(['company_id', 'status']);
            $table->index(['company_id', 'renewal_date']);
            $table->foreign(['company_id', 'customer_id'], 'service_agreements_customer_fk')
                ->references(['company_id', 'id'])->on('customers')->restrictOnDelete();
            $table->foreign(['company_id', 'template_id'], 'service_agreements_template_fk')
                ->references(['company_id', 'id'])->on('agreement_templates')->restrictOnDelete();
        });

        Schema::table('service_agreements', function (Blueprint $table): void {
            $table->foreign(['company_id', 'renewed_from_agreement_id'], 'service_agreements_renewed_fk')
                ->references(['company_id', 'id'])->on('service_agreements')->restrictOnDelete();
        });

        Schema::create('service_agreement_equipment', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('service_agreement_id');
            $table->foreignId('equipment_id');
            $table->string('cadence', 20)->nullable();
            $table->unsignedSmallInteger('interval_months')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'service_agreement_id', 'equipment_id'], 'agreement_equipment_uniq');
            $table->foreign(['company_id', 'service_agreement_id'], 'agreement_equipment_agreement_fk')
                ->references(['company_id', 'id'])->on('service_agreements')->restrictOnDelete();
            $table->foreign(['company_id', 'equipment_id'], 'agreement_equipment_unit_fk')
                ->references(['company_id', 'id'])->on('equipment')->restrictOnDelete();
        });

        Schema::create('agreement_visits', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('service_agreement_id');
            $table->foreignId('equipment_id');
            $table->date('due_date');
            $table->date('window_start');
            $table->date('window_end');
            $table->string('status', 30);
            $table->foreignId('work_order_id')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'service_agreement_id', 'equipment_id', 'due_date'], 'agreement_visits_uniq');
            $table->index(['company_id', 'status', 'due_date']);
            $table->foreign(['company_id', 'service_agreement_id'], 'agreement_visits_agreement_fk')
                ->references(['company_id', 'id'])->on('service_agreements')->restrictOnDelete();
            $table->foreign(['company_id', 'equipment_id'], 'agreement_visits_unit_fk')
                ->references(['company_id', 'id'])->on('equipment')->restrictOnDelete();
            $table->foreign(['company_id', 'work_order_id'], 'agreement_visits_order_fk')
                ->references(['company_id', 'id'])->on('work_orders')->restrictOnDelete();
        });

        Schema::create('projects', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('number', 20);
            $table->foreignId('customer_id');
            $table->foreignId('location_id')->nullable();
            $table->string('origin', 40);
            $table->string('source_type', 40)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->foreignId('source_work_order_id')->nullable();
            $table->foreignId('source_equipment_id')->nullable();
            $table->string('title');
            $table->string('status', 20);
            $table->unsignedInteger('estimated_total_cents')->default(0);
            $table->unsignedInteger('approved_budget_cents')->default(0);
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->text('scope')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['company_id', 'id']);
            $table->unique(['company_id', 'number']);
            $table->unique(['company_id', 'source_type', 'source_id'], 'projects_source_uniq');
            $table->index(['company_id', 'status']);
            $table->foreign(['company_id', 'customer_id'], 'projects_customer_fk')
                ->references(['company_id', 'id'])->on('customers')->restrictOnDelete();
            $table->foreign(['company_id', 'location_id'], 'projects_location_fk')
                ->references(['company_id', 'id'])->on('locations')->restrictOnDelete();
            $table->foreign(['company_id', 'source_work_order_id'], 'projects_order_fk')
                ->references(['company_id', 'id'])->on('work_orders')->restrictOnDelete();
            $table->foreign(['company_id', 'source_equipment_id'], 'projects_equipment_fk')
                ->references(['company_id', 'id'])->on('equipment')->restrictOnDelete();
        });

        Schema::create('project_estimates', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('project_id');
            $table->unsignedSmallInteger('version');
            $table->string('status', 20);
            $table->unsignedInteger('contingency_bps')->default(0);
            $table->unsignedInteger('subtotal_cents')->default(0);
            $table->unsignedInteger('total_cents')->default(0);
            $table->string('approved_by_name')->nullable();
            $table->dateTime('approved_at')->nullable();
            $table->dateTime('locked_at')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'project_id', 'version']);
            $table->unique(['company_id', 'id']);
            $table->foreign(['company_id', 'project_id'], 'project_estimates_project_fk')
                ->references(['company_id', 'id'])->on('projects')->restrictOnDelete();
        });

        Schema::create('project_estimate_lines', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('project_estimate_id');
            $table->string('category', 40);
            $table->string('description');
            $table->decimal('quantity', 12, 3);
            $table->unsignedInteger('unit_cost_cents');
            $table->unsignedInteger('unit_price_cents');
            $table->unsignedInteger('markup_bps')->default(0);
            $table->unsignedInteger('line_total_cents');
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
            $table->index(['company_id', 'project_estimate_id', 'sort'], 'project_estimate_lines_sort_idx');
            $table->foreign(['company_id', 'project_estimate_id'], 'project_estimate_lines_estimate_fk')
                ->references(['company_id', 'id'])->on('project_estimates')->restrictOnDelete();
        });

        Schema::create('project_phases', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('project_id');
            $table->string('name');
            $table->unsignedSmallInteger('sequence')->default(0);
            $table->date('planned_start')->nullable();
            $table->date('planned_end')->nullable();
            $table->unsignedInteger('planned_amount_cents')->default(0);
            $table->string('status', 20)->default('planned');
            $table->unsignedTinyInteger('completion_percent')->default(0);
            $table->timestamps();
            $table->unique(['company_id', 'id']);
            $table->index(['company_id', 'project_id', 'sequence']);
            $table->foreign(['company_id', 'project_id'], 'project_phases_project_fk')
                ->references(['company_id', 'id'])->on('projects')->restrictOnDelete();
        });

        Schema::create('project_milestones', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('project_id');
            $table->foreignId('project_phase_id')->nullable();
            $table->string('name');
            $table->unsignedSmallInteger('sequence')->default(0);
            $table->date('planned_on')->nullable();
            $table->unsignedInteger('planned_amount_cents')->default(0);
            $table->string('status', 20)->default('planned');
            $table->unsignedTinyInteger('completion_percent')->default(0);
            $table->boolean('billing_milestone')->default(false);
            $table->timestamps();
            $table->unique(['company_id', 'id']);
            $table->index(['company_id', 'project_id', 'sequence']);
            $table->foreign(['company_id', 'project_id'], 'project_milestones_project_fk')
                ->references(['company_id', 'id'])->on('projects')->restrictOnDelete();
            $table->foreign(['company_id', 'project_phase_id'], 'project_milestones_phase_fk')
                ->references(['company_id', 'id'])->on('project_phases')->restrictOnDelete();
        });

        Schema::create('project_cost_entries', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('project_id');
            $table->foreignId('project_phase_id')->nullable();
            $table->string('category', 40);
            $table->string('description');
            $table->foreignId('technician_id')->nullable();
            $table->string('vendor')->nullable();
            $table->decimal('quantity', 12, 3);
            $table->unsignedInteger('unit_cost_cents');
            $table->unsignedInteger('total_cents');
            $table->date('spent_on');
            $table->string('source_type', 40)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['company_id', 'source_type', 'source_id'], 'project_cost_source_uniq');
            $table->index(['company_id', 'project_id']);
            $table->foreign(['company_id', 'project_id'], 'project_costs_project_fk')
                ->references(['company_id', 'id'])->on('projects')->restrictOnDelete();
            $table->foreign(['company_id', 'project_phase_id'], 'project_costs_phase_fk')
                ->references(['company_id', 'id'])->on('project_phases')->restrictOnDelete();
            $table->foreign(['company_id', 'technician_id'], 'project_costs_tech_fk')
                ->references(['company_id', 'id'])->on('technicians')->restrictOnDelete();
        });

        Schema::create('change_orders', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('project_id');
            $table->string('number', 20);
            $table->text('description');
            $table->integer('amount_delta_cents');
            $table->string('status', 20);
            $table->string('approved_by_name')->nullable();
            $table->dateTime('approved_at')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'number']);
            $table->unique(['company_id', 'id']);
            $table->index(['company_id', 'project_id', 'status']);
            $table->foreign(['company_id', 'project_id'], 'change_orders_project_fk')
                ->references(['company_id', 'id'])->on('projects')->restrictOnDelete();
        });

        Schema::create('project_budget_adjustments', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('project_id');
            $table->foreignId('change_order_id')->nullable();
            $table->integer('amount_delta_cents');
            $table->unsignedInteger('budget_after_cents');
            $table->string('reason');
            $table->timestamps();
            $table->index(['company_id', 'project_id']);
            $table->foreign(['company_id', 'project_id'], 'project_adjustments_project_fk')
                ->references(['company_id', 'id'])->on('projects')->restrictOnDelete();
            $table->foreign(['company_id', 'change_order_id'], 'project_adjustments_change_fk')
                ->references(['company_id', 'id'])->on('change_orders')->restrictOnDelete();
        });

        Schema::create('project_deposits', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('project_id');
            $table->unsignedInteger('amount_cents');
            $table->string('status', 20);
            $table->string('method', 40)->nullable();
            $table->string('reference')->nullable();
            $table->foreignId('service_invoice_id')->nullable();
            $table->boolean('refundable')->default(true);
            $table->timestamps();
            $table->index(['company_id', 'project_id']);
            $table->foreign(['company_id', 'project_id'], 'project_deposits_project_fk')
                ->references(['company_id', 'id'])->on('projects')->restrictOnDelete();
            $table->foreign(['company_id', 'service_invoice_id'], 'project_deposits_invoice_fk')
                ->references(['company_id', 'id'])->on('service_invoices')->restrictOnDelete();
        });

        Schema::table('service_invoices', function (Blueprint $table): void {
            $table->foreign(['company_id', 'project_id'], 'service_invoices_project_fk')
                ->references(['company_id', 'id'])->on('projects')->restrictOnDelete();
        });

        Schema::table('service_invoice_items', function (Blueprint $table): void {
            $table->foreign(['company_id', 'milestone_id'], 'service_invoice_items_milestone_fk')
                ->references(['company_id', 'id'])->on('project_milestones')->restrictOnDelete();
        });

        $catalog = app(FieldCatalog::class);

        foreach (DB::table('companies')->orderBy('id')->pluck('id') as $companyId) {
            $catalog->seedAgreements((int) $companyId);
        }
    }

    public function down(): void
    {
        Schema::table('service_invoice_items', function (Blueprint $table): void {
            $table->dropForeign('service_invoice_items_milestone_fk');
        });
        Schema::table('service_invoices', function (Blueprint $table): void {
            $table->dropForeign('service_invoices_project_fk');
        });

        foreach ([
            'project_deposits',
            'project_budget_adjustments',
            'change_orders',
            'project_cost_entries',
            'project_milestones',
            'project_phases',
            'project_estimate_lines',
            'project_estimates',
            'projects',
            'agreement_visits',
            'service_agreement_equipment',
            'service_agreements',
            'agreement_templates',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
