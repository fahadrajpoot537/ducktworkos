<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

/**
 * Request-scoped tenant. Registered as a scoped binding so Octane drops it
 * between requests. ResolveTenant also clears it at the start of each request.
 */
final class TenantContext
{
    private ?int $companyId = null;

    private bool $bypassed = false;

    public function set(?int $companyId): void
    {
        $this->companyId = $companyId;
    }

    public function id(): ?int
    {
        return $this->companyId;
    }

    public function forget(): void
    {
        $this->companyId = null;
        $this->bypassed = false;
    }

    public function bypass(bool $on = true): void
    {
        $this->bypassed = $on;
    }

    public function isBypassed(): bool
    {
        return $this->bypassed;
    }
}
