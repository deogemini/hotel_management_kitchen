# Hotel subscriptions by USSD push (Snippe)

Hotels pay the platform for their plan with M-Pesa, Airtel Money, Mixx by Yas or Halotel.
This is separate from guest payments (`payments`), which are unchanged.

## Flow

1. A hotel is approved in `/platform-admin`; its free trial starts (`config('saas.trial_days')`).
2. In the last 7 days staff see a banner, and the hotel gets e-mails 7, 3 and 1 days before the end and when it ends.
3. When the time is over, every staff page redirects to `/billing`. Data is kept. The hotel leaves the public
   listing and takes no online requests until it pays.
4. The owner or manager picks a plan, 1/3/6/12 months and a phone number, then approves the USSD prompt with their PIN.
5. Snippe reports the result by webhook. If the webhook doesn't arrive, the waiting page and `billing:sync` ask Snippe.
6. The paid period starts when the current one ends, so paying early loses no days.

Never locked: demo hotels, and hotels with neither a trial end nor a paid-until date (those from before the SaaS
conversion). To start billing such a hotel, set "Free until" on its page in `/platform-admin`.
The same field gives a hotel more free days.

## Switching it on

1. Back up the database, then `php artisan migrate --force`.
2. In the Snippe dashboard create an API key with only `collection:create` and `collection:read`, and copy the webhook signing key.
3. In the server's `.env`:

       APP_URL=https://your-domain
       SNIPPE_API_KEY=snp_...
       SNIPPE_WEBHOOK_SECRET=whsec_...

   Then `php artisan config:cache`. The webhook address is `https://your-domain/webhooks/snippe` (HTTPS is required;
   it is sent with every payment). Set `SNIPPE_WEBHOOK_URL` only if it differs from `APP_URL`.
4. Add the scheduler to cron: `* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1`
5. Make one real payment on the cheapest plan and check it in `/platform-admin/payments`.

**Setting `SNIPPE_API_KEY` is what starts the pay-first lock.** Hotels whose trial is already over are locked at once;
extend "Free until" first if they need notice. Without the key nobody is locked and nobody can pay.

## Rules in the code

- Prices come from `config/saas.php`, never from the browser.
- A payment is credited only for the exact amount and currency, once, inside a locked transaction.
- Webhooks need a valid `X-Webhook-Signature`; without `SNIPPE_WEBHOOK_SECRET` all are rejected.
- A suspended hotel stays suspended even if it pays.
- A plan can be changed only when the paid period is over, and only to one that fits the hotel's current hotels, rooms and users.
- Not enforced yet: plan limits when a hotel adds rooms or users during a period.
