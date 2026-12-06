<?php

declare(strict_types=1);

namespace App\Services\Customers;

use Illuminate\Support\Facades\DB;

final class CustomerNumberer
{
    public function next(int $companyId): string
    {
        DB::table('numbering_sequences')->insertOrIgnore([
            'company_id' => $companyId,
            'key' => 'customer',
            'current' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $row = DB::table('numbering_sequences')
            ->where('company_id', $companyId)
            ->where('key', 'customer')
            ->lockForUpdate()
            ->first();

        if ($row === null) {
            return 'C-00001';
        }

        $next = (int) $row->current + 1;
        DB::table('numbering_sequences')->where('id', $row->id)->update([
            'current' => $next,
            'updated_at' => now(),
        ]);

        return 'C-'.str_pad((string) $next, 5, '0', STR_PAD_LEFT);
    }
}
