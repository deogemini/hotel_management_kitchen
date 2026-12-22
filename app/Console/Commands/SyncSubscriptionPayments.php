<?php

namespace App\Console\Commands;

use App\Models\SubscriptionPayment;
use App\Services\Billing\SnippeClient;
use App\Services\Billing\SubscriptionBilling;
use Illuminate\Console\Command;

/** Safety net for webhooks that never arrive. */
class SyncSubscriptionPayments extends Command
{
    protected $signature = 'billing:sync';

    protected $description = 'Ask Snippe for the result of pending subscription payments';

    public function handle(SubscriptionBilling $billing): int
    {
        if (! SnippeClient::configured()) {
            $this->line('SNIPPE_API_KEY is not set; nothing to check.');

            return self::SUCCESS;
        }

        // 40 per run keeps well inside Snippe's limit of 60 requests a minute.
        $payments = SubscriptionPayment::where('status', SubscriptionPayment::PENDING)
            ->whereNotNull('provider_reference')
            ->where('created_at', '>', now()->subDay())
            ->oldest('updated_at')->limit(40)->get();

        foreach ($payments as $payment) {
            $payment->touch();
            $result = $billing->refresh($payment, force: true);
            $this->line("{$result->uuid}: {$result->status}");
        }
        $this->info("Checked {$payments->count()} payments.");

        return self::SUCCESS;
    }
}
