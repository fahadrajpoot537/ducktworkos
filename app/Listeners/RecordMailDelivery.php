<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Services\Mail\DeliveryRecorder;
use Illuminate\Mail\Events\MessageSent;
use Symfony\Component\Mime\Header\UnstructuredHeader;

final class RecordMailDelivery
{
    public function __construct(private readonly DeliveryRecorder $recorder) {}

    public function handle(MessageSent $event): void
    {
        $header = $event->message->getHeaders()->get('X-Delivery-Key');

        if (! $header instanceof UnstructuredHeader) {
            return;
        }

        $key = trim($header->getValue());

        if ($key !== '') {
            $this->recorder->sent($key);
        }
    }
}
