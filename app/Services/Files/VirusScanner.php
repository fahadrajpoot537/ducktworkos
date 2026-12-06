<?php

declare(strict_types=1);

namespace App\Services\Files;

interface VirusScanner
{
    public function scan(string $absolutePath): void;
}
