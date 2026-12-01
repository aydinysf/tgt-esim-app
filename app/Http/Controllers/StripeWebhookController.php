<?php

namespace App\Http\Controllers;

use App\Models\IwcOrder;
use App\Services\StripeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class StripeWebhookController extends Controller
{
    public function handle(Request $request, StripeService $stripeService)
    {
        $payload = $request->getContent();
        $sigHeader = $request->header('Stripe-Signature');

        $event = $stripeService->constructWebhookEvent($payload, $sigHeader);

        if (!$event) {
            // If webhook secret is configured, reject invalid signatures strictly
            $hasSecret = !empty(\App\Models\Setting::get('stripe_webhook_secret') ?: config('services.stripe.webhook_secret'));
            if ($hasSecret) {
                return response()->json(['status' => false, 'message' => 'Invalid signature'], 400);
            }

            $decoded = json_decode($payload, true);
            if (!is_array($decoded) || empty($decoded['type'])) {
                return response()->json(['status' => false, 'message' => 'Invalid payload'], 400);
            }
            $type = $decoded['type'];
            $object = $decoded['data']['object'] ?? [];
        } else {
            $type = $event->type;
            $object = $event->data->object->toArray();
        }

        Log::info('Stripe webhook received', ['type' => $type, 'id' => $object['id'] ?? null]);

        if ($type === 'checkout.session.expired') {
            $sessionId = $object['id'] ?? null;
            $orderNo = $object['client_reference_id'] ?? ($object['metadata']['order_no'] ?? null);

            $order = null;
            if ($sessionId) {
                $order = IwcOrder::where('stripe_session_id', $sessionId)->first();
            }
            if (!$order && $orderNo) {
                $order = IwcOrder::where('order_no', $orderNo)->first();
            }

            if ($order && $order->payment_status === 'pending') {
                $order->update([
                    'payment_status' => 'expired',
                    'expired_at' => now(),
                    'error_message' => 'Stripe ödeme oturumunun süresi doldu.',
                ]);
            }
        } elseif ($type === 'payment_intent.canceled') {
            $piId = $object['id'] ?? null;
            if ($piId) {
                $order = IwcOrder::where('stripe_payment_intent_id', $piId)->first();
                if ($order && in_array($order->payment_status, ['pending', 'authorized'], true)) {
                    $order->update([
                        'payment_status' => 'voided',
                    ]);
                }
            }
        } elseif ($type === 'charge.refunded') {
            $piId = $object['payment_intent'] ?? null;
            if ($piId) {
                $order = IwcOrder::where('stripe_payment_intent_id', $piId)->first();
                if ($order && $order->payment_status === 'paid') {
                    $order->update([
                        'payment_status' => 'refunded',
                        'refunded_at' => $order->refunded_at ?? now(),
                    ]);
                }
            }
        }

        return response()->json(['status' => true]);
    }
}
