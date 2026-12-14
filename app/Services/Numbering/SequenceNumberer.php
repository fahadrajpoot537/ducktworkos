<?php

declare(strict_types=1);

namespace App\Services\Numbering;

use Illuminate\Support\Facades\DB;

final class SequenceNumberer
{
    public function next(int $companyId, string $key, string $prefix, int $width = 5): string
    {
        DB::table('numbering_sequences')->insertOrIgnore([
            'company_id' => $companyId,
            'key' => $key,
            'current' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $row = DB::table('numbering_sequences')
            ->where('company_id', $companyId)
            ->where('key', $key)
            ->lockForUpdate()
            ->first();

        if ($row === null) {
            return $prefix.str_pad('1', $width, '0', STR_PAD_LEFT);
        }

        $next = (int) $row->current + 1;
        DB::table('numbering_sequences')->where('id', $row->id)->update([
            'current' => $next,
            'updated_at' => now(),
        ]);

        return $prefix.str_pad((string) $next, $width, '0', STR_PAD_LEFT);
    }
}
