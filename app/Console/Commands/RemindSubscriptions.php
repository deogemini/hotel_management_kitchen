<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Services\Billing\SnippeClient;
use App\Support\Branding;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** E-mails hotels 7, 3 and 1 days before their free or paid time ends, and when it has ended. */
class RemindSubscriptions extends Command
{
    protected $signature = 'billing:remind';

    protected $description = 'E-mail hotels whose trial or subscription is about to end';

    public function handle(): int
    {
        if (! SnippeClient::configured()) {
            $this->line('SNIPPE_API_KEY is not set; no reminders sent.');

            return self::SUCCESS;
        }

        $sent = 0;
        $tenants = Tenant::whereIn('status', Tenant::OPERATIONAL_STATUSES)->where('is_demo', false)->whereNotNull('email')->get();
        foreach ($tenants as $tenant) {
            $end = $tenant->accessEndsAt();
            $days = $tenant->daysLeft();
            $justEnded = $end && $end->isPast() && $end->gt(now()->subDay());
            if (! $end || ! ($justEnded || (! $end->isPast() && in_array($days, [1, 3, 7], true)))) {
                continue;
            }
            $key = "billing-reminder-{$tenant->id}-{$end->timestamp}-{$days}";
            if (! Cache::add($key, 1, now()->addDays(2))) {
                continue;
            }

            $what = $tenant->subscription_ends_at ? 'subscription' : 'free trial';
            $when = $justEnded ? 'has ended' : 'ends on '.$tenant->localDate($end);
            try {
                Mail::raw(implode("\n", [
                    "The {$what} of {$tenant->name} on ".Branding::platformName()." {$when}.",
                    $justEnded ? 'Your data is safe. Pay to continue using the system.' : 'Pay before then to keep working without interruption. You keep your remaining days.',
                    '',
                    'Pay with M-Pesa, Airtel Money, Mixx by Yas or Halotel: '.route('billing.show'),
                ]), fn ($message) => $message->to($tenant->email)->subject("Your {$what} {$when}"));
                $sent++;
            } catch (Throwable $e) {
                Cache::forget($key);
                Log::warning('Subscription reminder not sent.', ['tenant_id' => $tenant->id, 'error' => $e->getMessage()]);
            }
        }
        $this->info("Sent {$sent} reminders.");

        return self::SUCCESS;
    }
}
