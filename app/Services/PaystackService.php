<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/** Thin client for the three Paystack calls we need. All amounts are KOBO. */
class PaystackService
{
    public function secret(): ?string
    {
        return config('services.paystack.secret');
    }

    public function configured(): bool
    {
        return filled($this->secret());
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl(rtrim(config('services.paystack.base_url'), '/'))
            ->withToken((string) $this->secret())
            ->acceptJson()
            ->timeout(20)
            ->retry(2, 300, throw: false);
    }

    /** @return array{authorization_url:string, access_code:string, reference:string} */
    public function initialize(string $email, int $kobo, string $reference, string $callbackUrl, array $metadata = []): array
    {
        $this->assertConfigured();

        $response = $this->http()->post('/transaction/initialize', [
            'email' => $email,
            'amount' => $kobo,
            'currency' => 'NGN',
            'reference' => $reference,
            'callback_url' => $callbackUrl,
            'metadata' => $metadata,
        ]);

        if (! $response->successful() || ! $response->json('status') || ! $response->json('data.authorization_url')) {
            report(new PaystackException('Initialize failed: ' . $response->body()));
            throw new PaystackException('We could not reach the payment provider. Please try again in a moment.');
        }

        return $response->json('data');
    }

    /** @return array<string, mixed> Paystack's `data` object for the transaction */
    public function verify(string $reference): array
    {
        $this->assertConfigured();

        $response = $this->http()->get('/transaction/verify/' . rawurlencode($reference));

        if (! $response->successful() || ! $response->json('status')) {
            throw new PaystackException('Could not verify the transaction right now.');
        }

        return $response->json('data') ?? [];
    }

    /** Paystack signs the RAW webhook body with HMAC-SHA512 using your secret key. */
    public function validSignature(string $payload, ?string $signature): bool
    {
        if (! $this->configured() || blank($signature)) {
            return false;
        }

        return hash_equals(hash_hmac('sha512', $payload, (string) $this->secret()), $signature);
    }

    private function assertConfigured(): void
    {
        if (! $this->configured()) {
            throw new PaystackException('Online payment is not available yet. Please pay at the school bursary.');
        }
    }
}
