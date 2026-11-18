<?php

namespace App\Console\Commands;

use App\Jobs\ReleaseExpiredReservationsJob;
use App\Services\OrderLifecycleService;
use Illuminate\Console\Command;

class ReleaseExpiredReservationsCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'commerce:release-expired-reservations
        {--batch=100 : Maximum orders to inspect per batch}
        {--queue : Dispatch to queue instead of running synchronously}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Release stock reservations for expired pending orders';

    public function handle(OrderLifecycleService $orderLifecycleService): int
    {
        $batchSize = max(1, (int) $this->option('batch'));

        if ((bool) $this->option('queue')) {
            ReleaseExpiredReservationsJob::dispatch($batchSize);
            $this->info('ReleaseExpiredReservationsJob dispatched to queue.');

            return self::SUCCESS;
        }

        $released = $orderLifecycleService->releaseExpiredOrders(now(), $batchSize);
        $this->info("Released {$released} expired pending order(s).");

        return self::SUCCESS;
    }
}
