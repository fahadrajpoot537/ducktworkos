<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('checklist_template_items')) {
            return;
        }

        $indexes = array_column(Schema::getIndexes('checklist_template_items'), 'name');

        if (! in_array('checklist_template_items_ulid_unique', $indexes, true)) {
            Schema::table('checklist_template_items', function (Blueprint $table): void {
                $table->unique('ulid');
            });
        }

        if (! in_array('checklist_items_sort_idx', $indexes, true)) {
            Schema::table('checklist_template_items', function (Blueprint $table): void {
                $table->index(['company_id', 'checklist_template_id', 'sort'], 'checklist_items_sort_idx');
            });
        }

        $foreigns = array_column(Schema::getForeignKeys('checklist_template_items'), 'name');

        if (! in_array('checklist_items_template_fk', $foreigns, true)) {
            Schema::table('checklist_template_items', function (Blueprint $table): void {
                $table->foreign(['company_id', 'checklist_template_id'], 'checklist_items_template_fk')
                    ->references(['company_id', 'id'])->on('checklist_templates')->restrictOnDelete();
            });
        }

        if (Schema::hasTable('work_orders')) {
            $orderForeigns = array_column(Schema::getForeignKeys('work_orders'), 'name');

            if (! in_array('work_orders_created_by_fk', $orderForeigns, true)) {
                Schema::table('work_orders', function (Blueprint $table): void {
                    $table->foreign(['company_id', 'created_by'], 'work_orders_created_by_fk')
                        ->references(['company_id', 'id'])->on('users')->restrictOnDelete();
                });
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('checklist_template_items')) {
            return;
        }

        Schema::table('checklist_template_items', function (Blueprint $table): void {
            $table->dropForeign('checklist_items_template_fk');
            $table->dropIndex('checklist_items_sort_idx');
            $table->dropUnique('checklist_template_items_ulid_unique');
        });
    }
};
