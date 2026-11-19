<?php

namespace App\Jobs;

use App\Services\ShippingService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class AutoCompleteDeliveredOrdersJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 120;

    /**
     * @var list<int>
     */
    public array $backoff = [5, 30, 60];

    public function __construct(
        public readonly int $batchSize = 100,
    ) {}

    public function handle(ShippingService $shippingService): void
    {
        $shippingService->autoCompleteDeliveredOrders(now(), $this->batchSize);
    }
}
