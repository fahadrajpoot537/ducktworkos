<?php

declare(strict_types=1);

namespace App\Services\Files;

final class NullVirusScanner implements VirusScanner
{
    public function scan(string $absolutePath): void {}
}
