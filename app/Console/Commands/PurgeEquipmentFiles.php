<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Files\EquipmentFileStore;
use Illuminate\Console\Command;

final class PurgeEquipmentFiles extends Command
{
    protected $signature = 'equipment:purge-files';

    protected $description = 'Delete stored files whose soft-deleted rows are past the retention period.';

    public function handle(EquipmentFileStore $store): int
    {
        $removed = $store->purgeExpired();
        $this->info('Purged '.$removed.' equipment file records.');

        return self::SUCCESS;
    }
}
