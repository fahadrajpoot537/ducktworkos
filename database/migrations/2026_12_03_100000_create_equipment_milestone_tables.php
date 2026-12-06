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
        if (Schema::hasTable('equipment_service_events')) {
            return;
        }

        if (! Schema::hasTable('numbering_sequences')) {
            $this->createSequences();
        }

        $this->resumeAfterPartial();
    }

    private function createSequences(): void
    {
        Schema::create('numbering_sequences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('key', 40);
            $table->unsignedInteger('current')->default(0);
            $table->timestamps();

            $table->unique(['company_id', 'key']);
        });

        Schema::table('customers', function (Blueprint $table): void {
            $table->string('customer_number', 20)->nullable()->after('ulid');
            $table->string('legal_name')->nullable()->after('company_name');
            $table->string('status', 20)->default('active')->after('type');
            $table->string('billing_email')->nullable()->after('email');
            $table->string('billing_phone', 40)->nullable()->after('phone');
            $table->string('search_name')->default('')->after('name');
            $table->foreignId('created_by')->nullable()->after('notes')->constrained('users')->nullOnDelete();
            $table->unique(['company_id', 'id']);
            $table->unique(['company_id', 'customer_number']);
            $table->index(['company_id', 'status']);
            $table->index(['company_id', 'search_name']);
        });

        DB::table('customers')->orderBy('id')->select(['id', 'name', 'company_name', 'email', 'phone'])->chunkById(200, function ($rows): void {
            foreach ($rows as $row) {
                DB::table('customers')->where('id', $row->id)->update([
                    'search_name' => mb_strtolower(trim((string) $row->name)),
                    'legal_name' => $row->company_name,
                    'billing_email' => $row->email,
                    'billing_phone' => $row->phone,
                    'status' => 'active',
                ]);
            }
        });

        Schema::create('customer_contacts', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->string('name');
            $table->string('title')->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('phone_normalized', 40)->nullable();
            $table->boolean('is_billing_contact')->default(false);
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('primary_for_customer_id')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique('primary_for_customer_id');
            $table->index(['company_id', 'customer_id']);
            $table->index(['company_id', 'phone_normalized']);
            $table->foreign(['company_id', 'customer_id'])->references(['company_id', 'id'])->on('customers')->restrictOnDelete();
        });

        Schema::table('locations', function (Blueprint $table): void {
            $table->string('name')->nullable()->after('customer_id');
            $table->string('site_contact_name')->nullable();
            $table->string('site_contact_phone', 40)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->string('status', 20)->default('active');
            $table->text('notes')->nullable();
            $table->unique(['company_id', 'id']);
            $table->unique(['company_id', 'customer_id', 'id'], 'locations_company_customer_id_uniq');
            $table->index(['company_id', 'status']);
        });

        DB::table('locations')->orderBy('id')->select(['id', 'label'])->chunkById(200, function ($rows): void {
            foreach ($rows as $row) {
                DB::table('locations')->where('id', $row->id)->update([
                    'name' => $row->label,
                    'status' => 'active',
                ]);
            }
        });

        Schema::create('equipment_type_suggestions', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->unsignedSmallInteger('default_life_years')->nullable();
            $table->unsignedSmallInteger('failure_threshold_count')->default(3);
            $table->unsignedSmallInteger('failure_window_months')->default(12);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('equipment_types', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('name');
            $table->string('slug');
            $table->unsignedSmallInteger('default_life_years')->nullable();
            $table->unsignedSmallInteger('failure_threshold_count')->default(3);
            $table->unsignedSmallInteger('failure_window_months')->default(12);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'slug']);
            $table->unique(['company_id', 'id']);
            $table->index(['company_id', 'is_active']);
        });

        Schema::create('refrigerant_type_suggestions', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->boolean('is_phased_out')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('refrigerant_types', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('name');
            $table->string('slug');
            $table->boolean('is_phased_out')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'slug']);
            $table->unique(['company_id', 'id']);
        });

        Schema::table('equipment', function (Blueprint $table): void {
            $table->foreignId('customer_id')->nullable()->after('location_id')->constrained('customers')->restrictOnDelete();
            $table->foreignId('equipment_type_id')->nullable()->constrained('equipment_types')->nullOnDelete();
            $table->string('unit_tag', 40)->nullable();
            $table->foreignId('refrigerant_type_id')->nullable()->constrained('refrigerant_types')->nullOnDelete();
            $table->unsignedInteger('refrigerant_charge_grams')->nullable();
            $table->date('warranty_parts_expires_on')->nullable();
            $table->date('warranty_labor_expires_on')->nullable();
            $table->string('warranty_provider')->nullable();
            $table->text('warranty_notes')->nullable();
            $table->dateTime('decommissioned_at')->nullable();
            $table->foreignId('replaced_by_equipment_id')->nullable()->constrained('equipment')->nullOnDelete();
            $table->string('replacement_flag', 20)->default('none');
            $table->json('replacement_reasons')->nullable();
            $table->dateTime('replacement_flag_evaluated_at')->nullable();
            $table->date('flag_dismissed_until')->nullable();
            $table->string('flag_dismissed_reason')->nullable();
            $table->string('flag_dismissed_signature', 64)->nullable();
            $table->foreignId('flag_dismissed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->unique(['company_id', 'id']);
            $table->index(['company_id', 'customer_id']);
            $table->index(['company_id', 'equipment_type_id']);
            $table->index(['company_id', 'replacement_flag']);
            $table->index(['company_id', 'warranty_parts_expires_on']);
            $table->index(['company_id', 'warranty_labor_expires_on']);
            $table->index('qr_token');
        });

        DB::table('equipment')->where('serial_number', '')->update(['serial_number' => null]);
        DB::statement('update equipment set customer_id = (select customer_id from locations where locations.id = equipment.location_id) where customer_id is null');
        DB::statement('update equipment set warranty_parts_expires_on = warranty_expiry where warranty_parts_expires_on is null and warranty_expiry is not null');

        Schema::table('locations', function (Blueprint $table): void {
            $table->dropForeign(['customer_id']);
        });
        Schema::table('locations', function (Blueprint $table): void {
            $table->foreign(['company_id', 'customer_id'])->references(['company_id', 'id'])->on('customers')->restrictOnDelete();
        });
    }

    private function resumeAfterPartial(): void
    {
        if ($this->missingIndex('equipment', 'equipment_company_customer_location_fk')) {
            Schema::table('equipment', function (Blueprint $table): void {
                $table->dropForeign(['location_id']);
                $table->dropForeign(['customer_id']);
            });
            Schema::table('equipment', function (Blueprint $table): void {
                $table->foreign(['company_id', 'customer_id', 'location_id'], 'equipment_company_customer_location_fk')
                    ->references(['company_id', 'customer_id', 'id'])
                    ->on('locations')
                    ->restrictOnDelete();
            });
        }

        $this->clearDuplicateSerials();

        if ($this->missingIndex('equipment', 'equipment_company_serial_uniq')) {
            Schema::table('equipment', function (Blueprint $table): void {
                $table->unique(['company_id', 'manufacturer', 'serial_number'], 'equipment_company_serial_uniq');
            });
        }

        if (Schema::getConnection()->getDriverName() !== 'sqlite') {
            DB::statement('alter table equipment modify tonnage decimal(6,1) null');
        }

        Schema::create('equipment_files', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('equipment_id')->constrained('equipment')->restrictOnDelete();
            $table->string('kind', 20);
            $table->string('original_name');
            $table->string('stored_path');
            $table->string('mime', 120);
            $table->unsignedInteger('size_bytes');
            $table->char('sha256', 64);
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->string('thumbnail_path')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['company_id', 'equipment_id']);
            $table->foreign(['company_id', 'equipment_id'])->references(['company_id', 'id'])->on('equipment')->restrictOnDelete();
        });

        Schema::create('equipment_service_events', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('equipment_id')->constrained('equipment')->restrictOnDelete();
            $table->string('event_type', 40);
            $table->dateTime('occurred_at');
            $table->string('summary', 500);
            $table->json('details')->nullable();
            $table->boolean('is_failure')->default(false);
            $table->foreignId('refrigerant_type_id')->nullable()->constrained('refrigerant_types')->nullOnDelete();
            $table->unsignedInteger('refrigerant_amount_grams')->nullable();
            $table->foreignId('technician_id')->nullable()->constrained('technicians')->nullOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('source_type', 40)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->unsignedBigInteger('corrects_event_id')->nullable();
            $table->char('client_uuid', 36)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['company_id', 'client_uuid']);
            $table->index(['company_id', 'equipment_id', 'occurred_at', 'id'], 'equip_events_timeline_idx');
            $table->foreign(['company_id', 'equipment_id'])->references(['company_id', 'id'])->on('equipment')->restrictOnDelete();
        });

        $this->appendOnlyTriggers();

        if (DB::table('equipment_type_suggestions')->count() === 0) {
            $this->seedSuggestions();
        }

        if (! DB::table('platform_settings')->where('key', 'equipment.warranty_expiring_days')->exists()) {
            $this->seedSettings();
        }
    }

    private function missingIndex(string $table, string $name): bool
    {
        foreach (Schema::getIndexes($table) as $index) {
            if (($index['name'] ?? '') === $name) {
                return false;
            }
        }

        return true;
    }

    private function clearDuplicateSerials(): void
    {
        $groups = DB::table('equipment')
            ->select(['company_id', 'manufacturer', 'serial_number'])
            ->whereNotNull('serial_number')
            ->groupBy('company_id', 'manufacturer', 'serial_number')
            ->havingRaw('count(*) > 1')
            ->get();

        foreach ($groups as $group) {
            $ids = DB::table('equipment')
                ->where('company_id', $group->company_id)
                ->where('manufacturer', $group->manufacturer)
                ->where('serial_number', $group->serial_number)
                ->orderBy('id')
                ->pluck('id');

            $ids->shift();

            if ($ids->isNotEmpty()) {
                DB::table('equipment')->whereIn('id', $ids->all())->update(['serial_number' => null]);
            }
        }
    }

    public function down(): void
    {
        DB::unprepared('drop trigger if exists equipment_service_events_no_update');
        DB::unprepared('drop trigger if exists equipment_service_events_no_delete');

        foreach ([
            'equipment_service_events',
            'equipment_files',
            'equipment',
            'locations',
            'customer_contacts',
            'customers',
            'refrigerant_types',
            'equipment_types',
            'refrigerant_type_suggestions',
            'equipment_type_suggestions',
            'numbering_sequences',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }

    private function appendOnlyTriggers(): void
    {
        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            DB::unprepared('create trigger equipment_service_events_no_update before update on equipment_service_events begin select raise(abort, \'append-only\'); end');
            DB::unprepared('create trigger equipment_service_events_no_delete before delete on equipment_service_events begin select raise(abort, \'append-only\'); end');

            return;
        }

        DB::unprepared("create trigger equipment_service_events_no_update before update on equipment_service_events for each row signal sqlstate '45000' set message_text = 'append-only'");
        DB::unprepared("create trigger equipment_service_events_no_delete before delete on equipment_service_events for each row signal sqlstate '45000' set message_text = 'append-only'");
    }

    private function seedSuggestions(): void
    {
        $now = now();
        $types = [
            ['Rooftop unit', 'rtu', 15],
            ['Split system', 'split-system', 15],
            ['Heat pump', 'heat-pump', 15],
            ['Furnace', 'furnace', 20],
            ['Boiler', 'boiler', 20],
            ['Chiller', 'chiller', 25],
            ['Mini-split', 'mini-split', 15],
            ['Air handler', 'air-handler', 15],
            ['Condensing unit', 'condensing-unit', 15],
        ];

        foreach ($types as [$name, $slug, $years]) {
            DB::table('equipment_type_suggestions')->insert([
                'name' => $name,
                'slug' => $slug,
                'default_life_years' => $years,
                'failure_threshold_count' => 3,
                'failure_window_months' => 12,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $refrigerants = [
            ['R-410A', 'r-410a', false],
            ['R-22', 'r-22', true],
            ['R-32', 'r-32', false],
            ['R-454B', 'r-454b', false],
            ['R-134a', 'r-134a', false],
            ['R-404A', 'r-404a', true],
            ['R-407C', 'r-407c', false],
        ];

        foreach ($refrigerants as [$name, $slug, $phased]) {
            DB::table('refrigerant_type_suggestions')->insert([
                'name' => $name,
                'slug' => $slug,
                'is_phased_out' => $phased,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    private function seedSettings(): void
    {
        $now = now();
        $rows = [
            'equipment.warranty_expiring_days' => '60',
            'equipment.replacement.watch_age_percent' => '80',
            'equipment.files.max_bytes' => '10485760',
            'equipment.files.max_per_unit' => '20',
            'equipment.files.allowed' => 'jpg,png,webp,pdf',
            'equipment.files.retention_days' => '30',
        ];

        foreach ($rows as $key => $value) {
            DB::table('platform_settings')->insert([
                'key' => $key,
                'value' => $value,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }
};
