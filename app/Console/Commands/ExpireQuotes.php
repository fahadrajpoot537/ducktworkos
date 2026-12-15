<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Operations\CommercialDocuments;
use Illuminate\Console\Command;

final class ExpireQuotes extends Command
{
    protected $signature = 'quotes:expire';

    protected $description = 'Mark sent quotes past their valid date as expired. A second run changes nothing.';

    public function handle(CommercialDocuments $documents): int
    {
        $changed = $documents->expireQuotes();
        $this->info('Expired '.$changed.' quote'.($changed === 1 ? '' : 's').'.');

        return self::SUCCESS;
    }
}
