<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\EquipmentFile;
use App\Services\Files\EquipmentFileStore;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class GenerateEquipmentThumbnail implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $fileId) {}

    public function handle(EquipmentFileStore $store): void
    {
        $file = EquipmentFile::query()->withoutGlobalScopes()->whereKey($this->fileId)->first();

        if (! $file instanceof EquipmentFile || is_string($file->getAttribute('thumbnail_path'))) {
            return;
        }

        $store->writeThumbnail($file);
    }
}
