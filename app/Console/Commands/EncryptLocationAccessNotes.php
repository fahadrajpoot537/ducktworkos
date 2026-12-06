<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Location;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

final class EncryptLocationAccessNotes extends Command
{
    protected $signature = 'locations:encrypt-access-notes';

    protected $description = 'Encrypt location access notes that are still stored as plaintext.';

    public function handle(): int
    {
        $updated = 0;

        Location::query()->withoutGlobalScopes()->whereNotNull('access_notes')->orderBy('id')->chunkById(100, function ($locations) use (&$updated): void {
            foreach ($locations as $location) {
                $raw = DB::table('locations')->where('id', $location->id)->value('access_notes');

                if (! is_string($raw) || $raw === '' || $this->encrypted($raw)) {
                    continue;
                }

                $location->setAttribute('access_notes', $raw);
                $location->save();
                $updated++;
            }
        });

        $this->info('Encrypted '.$updated.' access notes.');

        return self::SUCCESS;
    }

    private function encrypted(string $value): bool
    {
        try {
            Crypt::decryptString($value);

            return true;
        } catch (\Throwable) {
            return false;
        }
    }
}
