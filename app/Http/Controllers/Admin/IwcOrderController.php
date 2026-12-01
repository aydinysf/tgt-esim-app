<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\IwcOrder;
use App\Services\IwcOrderDispatcher;
use App\Services\IwcOrderValidator;
use App\Services\StripeService;
use Illuminate\Http\Request;

class IwcOrderController extends Controller
{
    /**
     * List all IWC tour orders across all dealers (with focus on stuck/failed recovery).
     */
    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));
        $filter = $request->query('filter', 'all'); // all, stuck, paid, pending, voided, refunded, expired

        $query = IwcOrder::with(['user', 'branch', 'product'])->orderBy('id', 'desc');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('order_no', 'like', "%{$search}%")
                  ->orWhere('product_name', 'like', "%{$search}%")
                  ->orWhere('customer_first_name', 'like', "%{$search}%")
                  ->orWhere('customer_last_name', 'like', "%{$search}%")
                  ->orWhere('customer_email', 'like', "%{$search}%")
                  ->orWhere('iwc_order_id', 'like', "%{$search}%");
            });
        }

        if ($filter === 'stuck') {
            $query->whereIn('payment_status', ['paid', 'authorized'])
                  ->whereNull('iwc_order_id');
        } elseif (in_array($filter, ['paid', 'authorized', 'pending', 'voided', 'refunded', 'expired', 'failed'], true)) {
            $query->where('payment_status', $filter);
        }

        $orders = $query->paginate(20)->withQueryString();

        $stuckCount = IwcOrder::whereIn('payment_status', ['paid', 'authorized'])
            ->whereNull('iwc_order_id')
            ->count();

        return view('admin.iwc-orders.index', compact('orders', 'search', 'filter', 'stuckCount'));
    }

    /**
     * Update a stuck order's date, customer details, or variant-allowed required_data before retrying IWC.
     */
    public function update(Request $request, $id)
    {
        $order = IwcOrder::with('product')->findOrFail($id);

        if (!empty($order->iwc_order_id)) {
            return back()->with('error', "IWC sistemine iletilmiş sipariş (#{$order->iwc_order_id}) düzenlenemez.");
        }

        $validated = $request->validate([
            'service_date' => 'required|string|max:30',
            'customer_first_name' => 'required|string|min:2|max:100',
            'customer_last_name' => 'required|string|min:2|max:100',
            'customer_email' => 'required|email|max:150',
            'customer_phone' => 'required|string|max:30',
        ]);

        // Validate & normalize phone
        $phoneCheck = IwcOrderValidator::normalizeAndValidatePhone($validated['customer_phone']);
        if (!$phoneCheck['valid']) {
            return back()->with('error', $phoneCheck['error'])->withInput();
        }

        // Parse date & time parts from service_date ("YYYY-MM-DD HH:mm" or "YYYY-MM-DD")
        $parts = preg_split('/\s+/', trim($validated['service_date']));
        $datePart = $parts[0] ?? '';
        $timePart = $parts[1] ?? '00:00';
        $availabilityType = $order->product?->availability_type ?? 'time_period';

        $dateCheck = IwcOrderValidator::validateServiceDateTime($datePart, $timePart, $availabilityType);
        if (!$dateCheck['valid']) {
            return back()->with('error', $dateCheck['error'])->withInput();
        }

        // Strictly validate & whitelist required_data for this order's variant
        $rawRequired = is_array($request->input('required_data')) ? $request->input('required_data') : [];
        $productFields = $order->product?->required_order_data ?? [];
        $variantId = $order->product_variant_id ? (int) $order->product_variant_id : null;

        if (!empty($productFields)) {
            $reqCheck = IwcOrderValidator::validateAndBuildRequiredData($rawRequired, $productFields, $variantId);
            if (!$reqCheck['valid']) {
                return back()->with('error', reset($reqCheck['errors']))->withInput();
            }
            $filteredRequired = $reqCheck['payload'];
            $hotelName = $reqCheck['hotel_name'] ?? $order->hotel_name;
        } else {
            $filteredRequired = IwcOrderValidator::whitelistRequiredData($rawRequired, [], $variantId);
            $hotelName = $order->hotel_name;
        }

        $order->update([
            'service_date' => $dateCheck['full_service_date'],
            'customer_first_name' => trim($validated['customer_first_name']),
            'customer_last_name' => trim($validated['customer_last_name']),
            'customer_email' => trim($validated['customer_email']),
            'customer_phone' => $phoneCheck['normalized'],
            'hotel_name' => $hotelName,
            'required_data' => $filteredRequired,
        ]);

        return back()->with('success', "{$order->order_no} siparişi güncellendi. Şimdi 'IWC'ye Yeniden İlet' yapabilirsiniz.");
    }

    /**
     * Retry dispatching a stuck paid/authorized order to IWC (applies strict variant whitelist).
     */
    public function retryIwc($id, IwcOrderDispatcher $dispatcher, StripeService $stripeService)
    {
        $order = IwcOrder::with('product')->findOrFail($id);

        if (!$order->isPaid() && !$order->isAuthorized()) {
            return back()->with('error', 'Yalnızca ödemesi alınmış veya provizyondaki siparişler IWC sistemine iletilebilir.');
        }

        if (!empty($order->iwc_order_id)) {
            return back()->with('info', "Sipariş zaten IWC sisteminde kayıtlı (#{$order->iwc_order_id}).");
        }

        $wasAuthorized = $order->isAuthorized();
        $res = $dispatcher->dispatch($order, $order->product);

        if (!empty($res['success'])) {
            if ($wasAuthorized && $order->stripe_payment_intent_id) {
                $cap = $stripeService->capturePaymentIntent($order->stripe_payment_intent_id);
                if (!empty($cap['success'])) {
                    $order->update(['payment_status' => 'paid']);
                }
            }
            return back()->with('success', "{$order->order_no} IWC sistemine başarıyla iletildi (IWC #{$order->iwc_order_id}).");
        }

        return back()->with('error', "IWC iletim hatası ({$order->order_no}): " . ($res['message'] ?? 'Bilinmeyen hata'));
    }

    /**
     * Issue a Stripe Refund (or void uncaptured authorization) for an order that cannot be fulfilled.
     */
    public function refund($id, StripeService $stripeService)
    {
        $order = IwcOrder::findOrFail($id);

        if ($order->isRefunded() || $order->isVoided()) {
            return back()->with('info', "{$order->order_no} zaten iade / iptal edilmiş.");
        }

        if (!$order->isPaid() && !$order->isAuthorized()) {
            return back()->with('error', 'Ödemesi alınmamış sipariş iade edilemez.');
        }

        if (empty($order->stripe_payment_intent_id)) {
            return back()->with('error', 'Bu siparişe ait Stripe PaymentIntent kodu bulunamadı.');
        }

        $res = $stripeService->refundPaymentIntent($order->stripe_payment_intent_id);

        if (!empty($res['success'])) {
            $newStatus = ($res['action'] ?? 'refunded') === 'voided' ? 'voided' : 'refunded';
            $order->update([
                'payment_status' => $newStatus,
                'refund_id' => $res['refund_id'] ?? null,
                'refunded_at' => now(),
            ]);

            $label = $newStatus === 'voided' ? 'Provizyon iptal edildi (void)' : 'Stripe iadesi tamamlandı';
            return back()->with('success', "{$order->order_no}: {$label} (Ref: " . ($res['refund_id'] ?? '-') . ").");
        }

        return back()->with('error', $res['message'] ?? 'Stripe iadesi gerçekleştirilemedi.');
    }

    /**
     * Refresh order status directly from IWC GET /v2/orders/{id}.
     */
    public function syncStatus($id, IwcOrderDispatcher $dispatcher)
    {
        $order = IwcOrder::findOrFail($id);
        $res = $dispatcher->refreshStatus($order);

        if (!empty($res['success'])) {
            return back()->with('success', "{$order->order_no} güncel IWC durumu: {$res['iwc_status']}");
        }

        return back()->with('error', $res['message'] ?? 'IWC durumu sorgulanamadı.');
    }
}
