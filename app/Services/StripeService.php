<?php

namespace App\Services;

use App\Models\IwcOrder;
use Illuminate\Support\Facades\Log;
use Stripe\Checkout\Session as StripeSession;
use Stripe\Event as StripeEvent;
use Stripe\PaymentIntent;
use Stripe\Refund;
use Stripe\Stripe;
use Stripe\Webhook;

class StripeService
{
    protected string $secretKey;
    protected string $publishableKey;
    protected string $webhookSecret;

    public function __construct()
    {
        $this->secretKey = (string) (\App\Models\Setting::get('stripe_secret') ?: config('services.stripe.secret', ''));
        $this->publishableKey = (string) (\App\Models\Setting::get('stripe_key') ?: config('services.stripe.key', ''));
        $this->webhookSecret = (string) (\App\Models\Setting::get('stripe_webhook_secret') ?: config('services.stripe.webhook_secret', ''));
    }

    public function isConfigured(): bool
    {
        return !empty($this->secretKey);
    }

    public function getPublishableKey(): string
    {
        return $this->publishableKey;
    }

    /**
     * Create a Stripe Checkout Session for an IwcOrder.
     * Uses manual capture (authorize first, capture only after IWC confirms order)
     * and disables Adaptive Pricing so Checkout stays strictly in EUR.
     */
    public function createCheckoutSession(IwcOrder $order, string $successUrl, string $cancelUrl): array
    {
        if (!$this->isConfigured()) {
            return [
                'success' => false,
                'message' => 'Stripe API anahtarı (.env içerisinde STRIPE_SECRET) henüz tanımlanmamış.',
                'url' => null,
            ];
        }

        try {
            Stripe::setApiKey($this->secretKey);

            $unitAmountCents = (int) round(($order->total_amount / max(1, $order->quantity)) * 100);
            $currency = strtolower($order->currency ?: 'eur');

            $params = [
                'line_items' => [[
                    'price_data' => [
                        'currency' => $currency,
                        'product_data' => [
                            'name' => $order->product_name . ($order->variant_label ? ' - ' . $order->variant_label : ''),
                            'description' => "Rezervasyon Tarihi: {$order->service_date} | Müşteri: {$order->customer_first_name} {$order->customer_last_name}",
                        ],
                        'unit_amount' => $unitAmountCents,
                    ],
                    'quantity' => $order->quantity,
                ]],
                'mode' => 'payment',
                'payment_intent_data' => [
                    'capture_method' => 'manual',
                    'metadata' => [
                        'order_id' => (string) $order->id,
                        'order_no' => $order->order_no,
                        'iwc_product_id' => (string) $order->iwc_product_id,
                    ],
                ],
                'adaptive_pricing' => [
                    'enabled' => false,
                ],
                'customer_email' => $order->customer_email,
                'client_reference_id' => $order->order_no,
                'metadata' => [
                    'order_id' => (string) $order->id,
                    'order_no' => $order->order_no,
                    'iwc_product_id' => (string) $order->iwc_product_id,
                    'service_date' => $order->service_date,
                ],
                'success_url' => $successUrl . (str_contains($successUrl, '?') ? '&' : '?') . 'session_id={CHECKOUT_SESSION_ID}',
                'cancel_url' => $cancelUrl,
            ];

            $session = StripeSession::create($params);

            return [
                'success' => true,
                'session_id' => $session->id,
                'url' => $session->url,
            ];
        } catch (\Throwable $e) {
            Log::error('Stripe createCheckoutSession error: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Stripe ödeme oturumu başlatılamadı: ' . $e->getMessage(),
                'url' => null,
            ];
        }
    }

    /**
     * Retrieve a Checkout Session from Stripe (expanded with payment_intent to inspect capture state).
     */
    public function retrieveSession(string $sessionId): ?StripeSession
    {
        if (!$this->isConfigured()) {
            return null;
        }

        try {
            Stripe::setApiKey($this->secretKey);
            return StripeSession::retrieve([
                'id' => $sessionId,
                'expand' => ['payment_intent'],
            ]);
        } catch (\Throwable $e) {
            Log::error('Stripe retrieveSession error: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Capture a previously authorized PaymentIntent after IWC confirms the booking.
     */
    public function capturePaymentIntent(string $paymentIntentId): array
    {
        if (!$this->isConfigured()) {
            return ['success' => false, 'message' => 'Stripe yapılandırılmamış.'];
        }

        if (str_starts_with($paymentIntentId, 'sim_')) {
            return ['success' => true, 'status' => 'succeeded'];
        }

        try {
            Stripe::setApiKey($this->secretKey);
            $pi = PaymentIntent::retrieve($paymentIntentId);

            if ($pi->status === 'succeeded') {
                return ['success' => true, 'status' => 'succeeded'];
            }

            if ($pi->status === 'requires_capture') {
                $captured = $pi->capture();
                return ['success' => true, 'status' => $captured->status];
            }

            return ['success' => false, 'message' => "Ödeme durumu tahsilata uygun değil: {$pi->status}"];
        } catch (\Throwable $e) {
            Log::error("Stripe capturePaymentIntent ({$paymentIntentId}) error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Stripe tahsilat (capture) hatası: ' . $e->getMessage()];
        }
    }

    /**
     * Cancel (void) an uncaptured authorization when IWC rejects the booking so customer is not charged.
     */
    public function cancelPaymentIntent(string $paymentIntentId): array
    {
        if (!$this->isConfigured()) {
            return ['success' => false, 'message' => 'Stripe yapılandırılmamış.'];
        }

        if (str_starts_with($paymentIntentId, 'sim_')) {
            return ['success' => true, 'status' => 'canceled'];
        }

        try {
            Stripe::setApiKey($this->secretKey);
            $pi = PaymentIntent::retrieve($paymentIntentId);

            if ($pi->status === 'canceled') {
                return ['success' => true, 'status' => 'canceled'];
            }

            if (in_array($pi->status, ['requires_capture', 'requires_payment_method', 'requires_confirmation', 'requires_action'], true)) {
                $canceled = $pi->cancel(['cancellation_reason' => 'abandoned']);
                return ['success' => true, 'status' => $canceled->status];
            }

            return ['success' => false, 'message' => "Provizyon iptal edilemedi (Durum: {$pi->status})."];
        } catch (\Throwable $e) {
            Log::error("Stripe cancelPaymentIntent ({$paymentIntentId}) error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Stripe provizyon iptal hatası: ' . $e->getMessage()];
        }
    }

    /**
     * Refund a captured PaymentIntent (or cancel if still uncaptured).
     */
    public function refundPaymentIntent(string $paymentIntentId, ?string $reason = 'requested_by_customer'): array
    {
        if (!$this->isConfigured()) {
            return ['success' => false, 'message' => 'Stripe yapılandırılmamış.'];
        }

        if (str_starts_with($paymentIntentId, 'sim_')) {
            return ['success' => true, 'refund_id' => 're_sim_' . substr($paymentIntentId, 4), 'action' => 'refunded'];
        }

        try {
            Stripe::setApiKey($this->secretKey);
            $pi = PaymentIntent::retrieve($paymentIntentId);

            if ($pi->status === 'requires_capture') {
                $pi->cancel(['cancellation_reason' => 'requested_by_customer']);
                return ['success' => true, 'refund_id' => 'void_' . $pi->id, 'action' => 'voided'];
            }

            if ($pi->status === 'canceled') {
                return ['success' => true, 'refund_id' => 'void_' . $pi->id, 'action' => 'voided'];
            }

            $refundParams = ['payment_intent' => $paymentIntentId];
            if (in_array($reason, ['duplicate', 'fraudulent', 'requested_by_customer'], true)) {
                $refundParams['reason'] = $reason;
            }

            $refund = Refund::create($refundParams);

            return [
                'success' => true,
                'refund_id' => $refund->id,
                'status' => $refund->status,
                'action' => 'refunded',
            ];
        } catch (\Throwable $e) {
            Log::error("Stripe refundPaymentIntent ({$paymentIntentId}) error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Stripe iade hatası: ' . $e->getMessage()];
        }
    }

    /**
     * Verify and construct a Stripe Webhook event.
     */
    public function constructWebhookEvent(string $payload, ?string $sigHeader): ?StripeEvent
    {
        if (empty($this->webhookSecret) || empty($sigHeader)) {
            return null;
        }

        try {
            return Webhook::constructEvent($payload, $sigHeader, $this->webhookSecret);
        } catch (\Throwable $e) {
            Log::warning('Stripe webhook signature verification failed: ' . $e->getMessage());
            return null;
        }
    }
}
