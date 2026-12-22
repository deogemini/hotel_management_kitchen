<?php

namespace App\Services\Billing;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Snippe mobile money collections (https://docs.snippe.sh, API 2026-01-25).
 * The key needs only the collection:create and collection:read scopes.
 */
class SnippeClient
{
    public static function configured(): bool
    {
        return filled(config('services.snippe.api_key'));
    }

    /** Sends the USSD push. Returns the payment data ("reference", "status", ...). */
    public function createMobilePayment(array $payload, string $idempotencyKey): array
    {
        return $this->data(fn () => $this->request()
            ->withHeaders(['Idempotency-Key' => $idempotencyKey])
            ->post('/v1/payments', ['payment_type' => 'mobile'] + $payload));
    }

    public function payment(string $reference): array
    {
        return $this->data(fn () => $this->request()->get('/v1/payments/'.rawurlencode($reference)));
    }

    /** Shows the USSD prompt again for a payment that is still pending. */
    public function push(string $reference): void
    {
        $this->data(fn () => $this->request()->post('/v1/payments/'.rawurlencode($reference).'/push'));
    }

    /** X-Webhook-Signature = hex(HMAC-SHA256(secret, "{timestamp}.{raw body}")) */
    public function validSignature(string $rawBody, ?string $timestamp, ?string $signature): bool
    {
        $secret = (string) config('services.snippe.webhook_secret');
        if ($secret === '' || ! $timestamp || ! $signature) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $timestamp.'.'.$rawBody, $secret), strtolower($signature));
    }

    private function request(): PendingRequest
    {
        // One retry is safe: creating a payment always carries its idempotency key.
        return Http::baseUrl(rtrim((string) config('services.snippe.base_url'), '/'))
            ->withToken((string) config('services.snippe.api_key'))
            ->acceptJson()->asJson()
            ->connectTimeout(5)->timeout(15)
            ->retry(2, 500, fn (Throwable $e) => $e instanceof ConnectionException
                || ($e instanceof RequestException && $e->response->serverError()), throw: false);
    }

    private function data(callable $send): array
    {
        if (! self::configured()) {
            throw new SnippeException('SNIPPE_API_KEY is not set.');
        }

        try {
            /** @var Response $response */
            $response = $send();
        } catch (ConnectionException $e) {
            throw new SnippeException('Could not reach Snippe: '.$e->getMessage(), 0, $e);
        }

        if (! $response->successful() || $response->json('status') === 'error') {
            throw new SnippeException(sprintf('Snippe HTTP %d %s: %s', $response->status(),
                $response->json('error_code', ''), $response->json('message', 'no message')), $response->status());
        }

        return (array) $response->json('data', []);
    }
}
