<?php

namespace App\Console\Commands;

use App\Jobs\AutoCompleteDeliveredOrdersJob;
use App\Services\ShippingService;
use Illuminate\Console\Command;

class AutoCompleteDeliveredOrdersCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'commerce:auto-complete-orders
        {--batch=100 : Maximum orders to inspect per batch}
        {--queue : Dispatch to queue instead of running synchronously}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Automatically complete shipped orders after the delivery confirmation window';

    public function handle(ShippingService $shippingService): int
    {
        $batchSize = max(1, (int) $this->option('batch'));

        if ((bool) $this->option('queue')) {
            AutoCompleteDeliveredOrdersJob::dispatch($batchSize);
            $this->info('AutoCompleteDeliveredOrdersJob dispatched to queue.');

            return self::SUCCESS;
        }

        $completed = $shippingService->autoCompleteDeliveredOrders(now(), $batchSize);
        $this->info("Auto-completed {$completed} delivered order(s).");

        return self::SUCCESS;
    }
}
