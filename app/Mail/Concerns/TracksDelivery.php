<?php

declare(strict_types=1);

namespace App\Mail\Concerns;

use App\Services\Mail\DeliveryRecorder;
use Illuminate\Mail\Mailables\Headers;
use Throwable;

trait TracksDelivery
{
    public int $tries = 3;

    public ?string $deliveryKey = null;

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [15, 60, 180];
    }

    public function headers(): Headers
    {
        return new Headers(text: is_string($this->deliveryKey) && $this->deliveryKey !== ''
            ? ['X-Delivery-Key' => $this->deliveryKey]
            : []);
    }

    public function failed(Throwable $exception): void
    {
        if (! is_string($this->deliveryKey) || $this->deliveryKey === '') {
            return;
        }

        app(DeliveryRecorder::class)->failed($this->deliveryKey);
    }
}
