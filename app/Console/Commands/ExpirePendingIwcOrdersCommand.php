<?php

namespace App\Console\Commands;

use App\Models\IwcOrder;
use Illuminate\Console\Command;

class ExpirePendingIwcOrdersCommand extends Command
{
    protected $signature = 'iwc:expire-pending-orders {--hours=24 : Expire pending orders older than this many hours}';
    protected $description = 'Mark abandoned unpaid IWC tour orders as expired after the Stripe Checkout session window.';

    public function handle(): int
    {
        $hours = max(1, (int) $this->option('hours'));
        $cutoff = now()->subHours($hours);

        $count = IwcOrder::where('payment_status', 'pending')
            ->where('created_at', '<=', $cutoff)
            ->update([
                'payment_status' => 'expired',
                'expired_at' => now(),
                'error_message' => "Ödeme süresi ({$hours} saat) dolduğu için sipariş otomatik iptal edildi.",
            ]);

        $this->info("Expired {$count} pending IWC order(s) older than {$hours} hours.");

        return self::SUCCESS;
    }
}
