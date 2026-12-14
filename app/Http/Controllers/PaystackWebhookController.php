<?php

namespace App\Http\Controllers;

use App\Services\FeeService;
use App\Services\PaystackService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class PaystackWebhookController extends Controller
{
    public function __invoke(Request $request, PaystackService $paystack, FeeService $fees)
    {
        $payload = $request->getContent();

        if (! $paystack->validSignature($payload, $request->header('x-paystack-signature'))) {
            Log::warning('Paystack webhook rejected: bad signature', ['ip' => $request->ip()]);

            return response('Invalid signature', 401);
        }

        $event = json_decode($payload, true) ?: [];

        // charge.success is the one that credits an invoice; everything else is acknowledged and ignored.
        if (($event['event'] ?? null) === 'charge.success' && ! empty($event['data']['reference'])) {
            $fees->confirmOnline($event['data']['reference'], $event['data']);
        }

        return response('OK', 200);
    }
}
