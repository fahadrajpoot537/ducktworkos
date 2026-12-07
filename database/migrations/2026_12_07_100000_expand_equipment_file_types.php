<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('platform_settings')
            ->where('key', 'equipment.files.allowed')
            ->where('value', 'jpg,png,webp,pdf')
            ->update([
                'value' => 'jpg,png,webp,gif,bmp,tiff,heic,heif,avif,pdf,txt,csv,doc,docx,xls,xlsx,ppt,pptx',
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        DB::table('platform_settings')
            ->where('key', 'equipment.files.allowed')
            ->where('value', 'jpg,png,webp,gif,bmp,tiff,heic,heif,avif,pdf,txt,csv,doc,docx,xls,xlsx,ppt,pptx')
            ->update([
                'value' => 'jpg,png,webp,pdf',
                'updated_at' => now(),
            ]);
    }
};
