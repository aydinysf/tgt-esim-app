<?php

namespace App\Services;

use App\Models\IwcOrder;
use App\Models\IwcProduct;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class IwcOrderDispatcher
{
    public function __construct(
        protected IwcService $iwcService
    ) {}

    /**
     * Build the exact IWC POST /v2/orders payload with variant-level whitelist applied.
     */
    public function buildPayload(IwcOrder $order, ?IwcProduct $product = null): array
    {
        $product = $product ?? $order->product ?? IwcProduct::find($order->iwc_product_id);
        $rawRequiredData = is_array($order->required_data) ? $order->required_data : [];

        // Strictly enforce variant whitelist so disallowed keys (e.g. [age] on Adult) are NEVER sent
        $filteredRequiredData = $product
            ? $product->filterRequiredDataForVariant($rawRequiredData, $order->product_variant_id ? (int) $order->product_variant_id : null)
            : $rawRequiredData;

        return [
            'product_id' => (int) $order->iwc_product_id,
            'first_name' => $order->customer_first_name,
            'last_name' => $order->customer_last_name,
            'phone_number' => $order->customer_phone,
            'email' => $order->customer_email,
            'service_date' => $order->service_date,
            'language' => 'en',
            'external_reference' => $order->order_no,
            'required_data' => $filteredRequiredData,
            'variants' => [
                [
                    'product_variant_id' => (int) $order->product_variant_id,
                    'quantity' => (int) $order->quantity,
                ]
            ],
            'send_email' => false,
            'payment_owner' => config('services.iwc.payment_owner', 'polosim'),
            'payment_gateway' => $order->payment_method === 'paypal' ? 'paypal' : 'stripe',
            'payment_id' => $order->stripe_payment_intent_id ?: ($order->stripe_session_id ?: 'pi_' . Str::random(16)),
        ];
    }

    /**
     * Transmit an order to IWC API, storing full error details and masking PII in logs.
     */
    public function dispatch(IwcOrder $order, ?IwcProduct $product = null): array
    {
        if (!$this->iwcService->isConfigured()) {
            $errMsg = 'IWC API kimlik bilgileri sunucu ortamında (.env) henüz tanımlanmamış.';
            $order->update([
                'iwc_order_status' => 'unconfigured',
                'error_message' => $errMsg,
                'iwc_errors' => [
                    'message' => $errMsg,
                    'details' => [$errMsg],
                    'raw_errors' => [],
                ],
            ]);
            return ['success' => false, 'message' => $errMsg, 'errors' => [$errMsg]];
        }

        $payload = $this->buildPayload($order, $product);

        // Persist whitelisted required_data back on order so DB reflects what was actually sent
        if ($order->required_data !== $payload['required_data']) {
            $order->required_data = $payload['required_data'];
        }

        Log::info("IWC API createOrder dispatch for {$order->order_no}", IwcOrderValidator::maskSensitiveData($payload));
        $iwcResult = $this->iwcService->createOrder($payload);
        Log::info("IWC API createOrder response for {$order->order_no}", [
            'status' => $iwcResult['status'] ?? false,
            'status_code' => $iwcResult['status_code'] ?? null,
            'iwc_order_id' => $iwcResult['data']['id'] ?? null,
            'iwc_status' => $iwcResult['data']['status'] ?? null,
            'message' => $iwcResult['message'] ?? null,
            'errors' => $iwcResult['errors'] ?? null,
        ]);

        if (!empty($iwcResult['status']) && !empty($iwcResult['data']['id'])) {
            $order->update([
                'required_data' => $payload['required_data'],
                'iwc_order_id' => $iwcResult['data']['id'],
                'iwc_order_status' => $iwcResult['data']['status'] ?? 'pending_review',
                'iwc_response_data' => $iwcResult['data'],
                'error_message' => null,
                'iwc_errors' => null,
            ]);

            return [
                'success' => true,
                'iwc_order_id' => $iwcResult['data']['id'],
                'iwc_status' => $iwcResult['data']['status'] ?? 'pending_review',
            ];
        }

        $extracted = IwcOrderValidator::extractIwcErrors((array) $iwcResult);
        $order->update([
            'required_data' => $payload['required_data'],
            'iwc_order_status' => 'failed',
            'error_message' => $extracted['summary'],
            'iwc_errors' => [
                'message' => $iwcResult['message'] ?? $extracted['summary'],
                'status_code' => $iwcResult['status_code'] ?? null,
                'details' => $extracted['details'],
                'raw_errors' => $extracted['raw_errors'],
            ],
            'iwc_response_data' => $iwcResult,
        ]);

        return [
            'success' => false,
            'message' => $extracted['summary'],
            'errors' => $extracted['details'],
        ];
    }

    /**
     * Pull latest order status from IWC GET /v2/orders/{id}.
     */
    public function refreshStatus(IwcOrder $order): array
    {
        if (empty($order->iwc_order_id)) {
            return ['success' => false, 'message' => 'Bu siparişin henüz IWC kayıt numarası yok.'];
        }

        $resp = $this->iwcService->getOrder($order->iwc_order_id);

        if (!empty($resp['status']) && !empty($resp['data'])) {
            $newStatus = $resp['data']['status'] ?? $order->iwc_order_status;
            $order->update([
                'iwc_order_status' => $newStatus,
                'iwc_response_data' => $resp['data'],
            ]);

            return [
                'success' => true,
                'iwc_status' => $newStatus,
                'data' => $resp['data'],
            ];
        }

        return [
            'success' => false,
            'message' => $resp['message'] ?? 'IWC sipariş durumu sorgulanamadı.',
        ];
    }
}
