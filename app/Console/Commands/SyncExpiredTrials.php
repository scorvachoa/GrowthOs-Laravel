<?php

namespace App\Console\Commands;

use App\Services\SubscriptionService;
use Illuminate\Console\Command;

class SyncExpiredTrials extends Command
{
    protected $signature = 'subscriptions:sync-expired';

    protected $description = 'Marca como expiradas las empresas con trial vencido y registra el evento en el historial';

    public function handle(SubscriptionService $subscriptions): int
    {
        $expired = $subscriptions->syncExpiredTrials();

        $this->info("Trials vencidos registrados: {$expired}");

        return Command::SUCCESS;
    }
}
