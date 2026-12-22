<?php

namespace App\Http\Controllers;

use App\Services\Billing\SnippeClient;
use App\Services\Billing\SubscriptionBilling;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * Snippe payment events. Nothing is believed without a valid signature.
 *
 * Old timestamps are accepted on purpose: Snippe retries for up to 24 minutes,
 * and replaying an event does nothing because a payment is credited only once.
 */
class SnippeWebhookController extends Controller
{
    public function __invoke(Request $request, SnippeClient $snippe, SubscriptionBilling $billing): Response
    {
        if (! $snippe->validSignature($request->getContent(), $request->header('X-Webhook-Timestamp'), $request->header('X-Webhook-Signature'))) {
            Log::warning('Rejected Snippe webhook: invalid signature, or SNIPPE_WEBHOOK_SECRET is not set.');

            return response('Invalid signature', 400);
        }

        $event = json_decode($request->getContent(), true);
        $type = is_array($event) ? (string) ($event['type'] ?? '') : '';
        $data = is_array($event['data'] ?? null) ? $event['data'] : [];

        if (str_starts_with($type, 'payment.')) {
            $payment = $billing->find($data);
            if ($payment) {
                $billing->apply($payment, ['status' => substr($type, 8)] + $data);
            } else {
                Log::notice('Snippe webhook for an unknown payment.', ['type' => $type, 'reference' => $data['reference'] ?? null]);
            }
        }

        return response('OK');
    }
}
