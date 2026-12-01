<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\IwcOrder;
use App\Models\IwcProduct;
use App\Services\IwcOrderDispatcher;
use App\Services\IwcOrderValidator;
use App\Services\IwcService;
use App\Services\StripeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class IwcController extends Controller
{
    /**
     * List all available IWC Experience & Tour products (hides €0.00 test items like "1gb").
     */
    public function index(Request $request)
    {
        $user = Auth::user();
        $effectiveCustomer = $user->getEffectiveCustomer();

        // Auto-sync products if the database table is empty on production
        if (IwcProduct::count() === 0) {
            try {
                \Illuminate\Support\Facades\Artisan::call('iwc:sync-products', ['--seed-from-json' => true]);
            } catch (\Throwable $e) {
                Log::warning('Initial IWC products auto-sync: ' . $e->getMessage());
            }
        }

        $search = trim((string) $request->query('search', ''));
        $sort = $request->query('sort', 'default');

        $query = IwcProduct::query()
            ->where('price', '>', 0)
            ->where(function ($q) {
                $q->whereNull('status')
                  ->orWhere('status', 'Available')
                  ->orWhere('status', 'available');
            });

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%");
            });
        }

        if ($sort === 'price_asc') {
            $query->orderBy('price', 'asc');
        } elseif ($sort === 'price_desc') {
            $query->orderBy('price', 'desc');
        } else {
            $query->orderBy('id', 'desc');
        }

        $products = $query->paginate(12)->withQueryString();

        // Count of customer's tour orders
        $tourOrdersCount = IwcOrder::where('user_id', $effectiveCustomer->id)->count();

        return view('customer.iwc.index', compact('products', 'effectiveCustomer', 'tourOrdersCount', 'search', 'sort'));
    }

    /**
     * Web endpoint to manually trigger product synchronization from IWC API
     */
    public function sync(Request $request)
    {
        try {
            \Illuminate\Support\Facades\Artisan::call('iwc:sync-products', ['--seed-from-json' => true]);
            $count = IwcProduct::where('price', '>', 0)->count();
            return back()->with('success', "IWC ürünleri başarıyla senkronize edildi. Toplam {$count} aktif tur/deneyim hazır.");
        } catch (\Throwable $e) {
            return back()->with('error', 'Senkronizasyon hatası: ' . $e->getMessage());
        }
    }

    /**
     * Show single product details & booking form
     */
    public function show($id, Request $request, IwcService $iwcService)
    {
        $user = Auth::user();
        $effectiveCustomer = $user->getEffectiveCustomer();

        $product = IwcProduct::where('price', '>', 0)->findOrFail($id);

        // Fetch live availability & latest required_order_data / variants from IWC if configured
        $liveData = null;
        if ($iwcService->isConfigured()) {
            $startDate = IwcOrderValidator::getMinServiceDate();
            $endDate = now(IwcOrderValidator::TIMEZONE)->addDays(30)->format('Y-m-d');
            $apiResp = $iwcService->getProduct($id, $startDate, $endDate);
            if (!empty($apiResp['status']) && !empty($apiResp['data'])) {
                $liveData = $apiResp['data'];

                // Keep cached variant & required_order_data schema fresh in DB
                $updates = [];
                if (isset($liveData['variants']) && is_array($liveData['variants'])) {
                    $updates['variants_data'] = $liveData['variants'];
                }
                if (isset($liveData['required_order_data']) && is_array($liveData['required_order_data'])) {
                    $updates['required_order_data'] = $liveData['required_order_data'];
                }
                if (!empty($liveData['availability_type'])) {
                    $updates['availability_type'] = $liveData['availability_type'];
                }
                if (!empty($updates)) {
                    $product->update($updates);
                    $product->refresh();
                }
            }
        }

        $variants = $product->variants_data ?? [];
        if (empty($variants) && !empty($liveData['variants'])) {
            $variants = $liveData['variants'];
        }

        $availabilityType = $liveData['availability_type'] ?? $product->availability_type ?? 'time_point';
        $requiredOrderData = $liveData['required_order_data'] ?? $product->required_order_data ?? [];
        $minServiceDate = IwcOrderValidator::getMinServiceDate();

        return view('customer.iwc.show', compact(
            'product',
            'variants',
            'effectiveCustomer',
            'liveData',
            'availabilityType',
            'requiredOrderData',
            'minServiceDate'
        ));
    }

    /**
     * AJAX endpoint to query real-time time slots for a specific date
     */
    public function getAvailability(Request $request, $id, IwcService $iwcService)
    {
        $date = trim((string) $request->query('date', ''));
        if ($date === '') {
            return response()->json(['status' => false, 'message' => 'Tarih belirtilmedi.'], 400);
        }

        $product = IwcProduct::where('price', '>', 0)->findOrFail($id);
        $availabilityType = $product->availability_type ?? 'time_point';

        // Block today & past dates in Europe/Istanbul
        $dateCheck = IwcOrderValidator::validateServiceDateTime($date, '12:00', $availabilityType);
        if (!$dateCheck['valid']) {
            return response()->json([
                'status' => false,
                'availability_type' => $availabilityType,
                'date' => $date,
                'message' => $dateCheck['error'],
                'slots' => [],
            ], 422);
        }

        // For time_period products, specific hourly slots are not required (whole day valid)
        if ($availabilityType === 'time_period') {
            return response()->json([
                'status' => true,
                'availability_type' => 'time_period',
                'date' => $date,
                'slots' => [
                    [
                        'start_time' => '00:00',
                        'end_time' => '23:55',
                        'available' => 100,
                        'status' => 'available',
                        'type' => 'time_period'
                    ]
                ]
            ]);
        }

        $slots = [];

        if ($iwcService->isConfigured()) {
            $apiResp = $iwcService->getProduct($id, $date, $date);
            if (!empty($apiResp['status']) && isset($apiResp['data']['availabilities'][$date])) {
                $slots = $apiResp['data']['availabilities'][$date];
            }
        }

        // Fallback to cached raw_data if live call unavailable
        if (empty($slots) && !empty($product->raw_data['availabilities'][$date])) {
            $slots = $product->raw_data['availabilities'][$date];
        }

        // Filter out passed or cutoff_passed slots
        $slots = array_values(array_filter($slots, function ($slot) {
            return empty($slot['cutoff_passed']) && empty($slot['has_passed']);
        }));

        return response()->json([
            'status' => true,
            'availability_type' => 'time_point',
            'date' => $date,
            'slots' => $slots
        ]);
    }

    /**
     * Validate all IWC rules strictly BEFORE redirecting to Stripe Checkout (manual capture).
     */
    public function checkout(Request $request, StripeService $stripeService, IwcService $iwcService)
    {
        $user = Auth::user();
        $effectiveCustomer = $user->getEffectiveCustomer();

        $product = IwcProduct::where('price', '>', 0)->findOrFail($request->input('product_id'));
        $availabilityType = $product->availability_type ?? 'time_point';

        $rules = [
            'product_id' => 'required|exists:iwc_products,id',
            'product_variant_id' => 'required',
            'service_date' => 'required|date_format:Y-m-d',
            'quantity' => 'required|integer|min:1|max:50',
            'customer_first_name' => 'required|string|min:2|max:100',
            'customer_last_name' => 'required|string|min:2|max:100',
            'customer_email' => 'required|email|max:150',
            'customer_phone' => 'required|string|max:30',
        ];

        if ($availabilityType === 'time_point') {
            $rules['service_time'] = 'required|string';
        } else {
            $rules['service_time'] = 'nullable|string';
        }

        $validated = $request->validate($rules);

        // 1. Validate & normalize phone to E.164
        $phoneCheck = IwcOrderValidator::normalizeAndValidatePhone($validated['customer_phone']);
        if (!$phoneCheck['valid']) {
            return back()->withErrors(['customer_phone' => $phoneCheck['error']])->with('error', $phoneCheck['error'])->withInput();
        }
        $normalizedPhone = $phoneCheck['normalized'];

        // 2. Validate date & time in Europe/Istanbul (strictly blocks today and past dates)
        $dateCheck = IwcOrderValidator::validateServiceDateTime(
            $validated['service_date'],
            $validated['service_time'] ?? null,
            $availabilityType
        );
        if (!$dateCheck['valid']) {
            return back()->withErrors(['service_date' => $dateCheck['error']])->with('error', $dateCheck['error'])->withInput();
        }
        $fullServiceDate = $dateCheck['full_service_date'];

        // 3. Validate selected variant belongs to this product
        $variant = IwcOrderValidator::findVariantOnProduct($product, $validated['product_variant_id']);
        if (!$variant) {
            return back()->with('error', 'Seçilen paket / varyant bu ürüne ait değil.')->withInput();
        }
        $variantId = (int) $variant['id'];
        $variantLabel = $variant['label'];
        $unitPrice = (float) $variant['price'];

        if ($unitPrice <= 0) {
            return back()->with('error', 'Bu paket şu anda satışa kapalıdır.')->withInput();
        }

        // 4. Validate variant-specific required_order_data & whitelist strictly
        $rawRequiredInput = is_array($request->input('required_data')) ? $request->input('required_data') : [];
        $reqValidation = IwcOrderValidator::validateAndBuildRequiredData(
            $rawRequiredInput,
            $product->required_order_data ?? [],
            $variantId
        );

        if (!$reqValidation['valid']) {
            $firstErr = reset($reqValidation['errors']);
            return back()->withErrors($reqValidation['errors'])->with('error', $firstErr)->withInput();
        }

        $requiredDataPayload = $reqValidation['payload'];
        // Store optional local hotel_name for display ONLY — never inject into IWC required_data unless whitelisted!
        $hotelName = $reqValidation['hotel_name'] ?: ($request->filled('hotel_name') ? trim((string) $request->input('hotel_name')) : null);

        // 5. Optional live availability check for time_point slots before payment
        if ($availabilityType === 'time_point' && $iwcService->isConfigured()) {
            $liveResp = $iwcService->getProduct($product->id, $validated['service_date'], $validated['service_date']);
            if (!empty($liveResp['status']) && isset($liveResp['data']['availabilities'][$validated['service_date']])) {
                $daySlots = $liveResp['data']['availabilities'][$validated['service_date']];
                $selectedTime = trim((string) $validated['service_time']);
                $matchedSlot = null;
                foreach ($daySlots as $slot) {
                    if (($slot['start_time'] ?? '') === $selectedTime) {
                        $matchedSlot = $slot;
                        break;
                    }
                }
                if ($matchedSlot !== null) {
                    $availableQty = (int) ($matchedSlot['available'] ?? 0);
                    $isUnavailable = ($matchedSlot['status'] ?? '') === 'full'
                        || !empty($matchedSlot['cutoff_passed'])
                        || !empty($matchedSlot['has_passed'])
                        || ($availableQty > 0 && $availableQty < (int) $validated['quantity'])
                        || $availableQty === 0;

                    if ($isUnavailable) {
                        return back()->with('error', "Seçilen tarih ve saat ({$fullServiceDate}) için yeterli kontenjan bulunmamaktadır.")->withInput();
                    }
                }
            }
        }

        $totalAmount = $unitPrice * (int) $validated['quantity'];
        $orderNo = 'IWC-' . date('Ymd') . '-' . strtoupper(Str::random(6));

        $branch = null;
        if ($user->isBranchUser() && $user->branch) {
            $branch = $user->branch;
        }

        // Create pending IwcOrder record
        $order = IwcOrder::create([
            'order_no' => $orderNo,
            'user_id' => $effectiveCustomer->id,
            'branch_id' => $branch?->id,
            'iwc_product_id' => $product->id,
            'product_name' => $product->name,
            'product_variant_id' => $variantId,
            'variant_label' => $variantLabel,
            'quantity' => (int) $validated['quantity'],
            'service_date' => $fullServiceDate,
            'customer_first_name' => trim($validated['customer_first_name']),
            'customer_last_name' => trim($validated['customer_last_name']),
            'customer_email' => trim($validated['customer_email']),
            'customer_phone' => $normalizedPhone,
            'hotel_name' => $hotelName,
            'required_data' => $requiredDataPayload,
            'total_amount' => $totalAmount,
            'currency' => $product->currency ?: 'EUR',
            'payment_method' => 'stripe',
            'payment_status' => 'pending',
        ]);

        $successUrl = route('customer.iwc.stripe.success', ['orderNo' => $order->order_no]);
        $cancelUrl = route('customer.iwc.stripe.cancel', ['orderNo' => $order->order_no]);

        // If Stripe is configured, create live Stripe Checkout Session (manual capture + EUR-only)
        if ($stripeService->isConfigured()) {
            $sessionResult = $stripeService->createCheckoutSession($order, $successUrl, $cancelUrl);

            if (!$sessionResult['success']) {
                $order->update([
                    'payment_status' => 'failed',
                    'error_message' => $sessionResult['message'],
                ]);
                return back()->with('error', $sessionResult['message'])->withInput();
            }

            $order->update(['stripe_session_id' => $sessionResult['session_id']]);
            return redirect()->away($sessionResult['url']);
        }

        // Fallback simulation mode if Stripe credentials not yet set
        $order->update([
            'payment_status' => 'authorized',
            'stripe_payment_intent_id' => 'sim_' . Str::random(16),
        ]);

        return redirect()->route('customer.iwc.stripe.success', [
            'orderNo' => $order->order_no,
            'simulated' => 1
        ])->with('info', 'Stripe API anahtarı tanımlanmadığı için test modunda ödeme simüle edildi.');
    }

    /**
     * Handle return from Stripe Checkout:
     * 1. Confirm authorization (requires_capture) or immediate payment (succeeded)
     * 2. Dispatch booking to IWC API (with strict variant whitelist)
     * 3. If IWC succeeds -> capture PaymentIntent (charge card)
     * 4. If IWC rejects -> cancel/void PaymentIntent immediately (customer is NOT charged!)
     */
    public function stripeSuccess(Request $request, $orderNo, IwcOrderDispatcher $dispatcher, StripeService $stripeService)
    {
        $order = IwcOrder::where('order_no', $orderNo)->firstOrFail();

        $paymentIntentId = $order->stripe_payment_intent_id;
        $requiresCapture = false;

        // Verify live Stripe session (expanded with payment_intent)
        $sessionId = $request->query('session_id') ?: $order->stripe_session_id;
        if ($sessionId && $stripeService->isConfigured() && !$request->boolean('simulated')) {
            $session = $stripeService->retrieveSession($sessionId);
            if ($session) {
                $pi = $session->payment_intent;
                $piId = is_string($pi) ? $pi : ($pi->id ?? null);
                $piStatus = is_object($pi) ? ($pi->status ?? null) : null;

                if ($piId) {
                    $paymentIntentId = $piId;
                }

                if ($piStatus === 'requires_capture') {
                    $requiresCapture = true;
                    $order->update([
                        'payment_status' => 'authorized',
                        'stripe_payment_intent_id' => $paymentIntentId,
                    ]);
                } elseif ($piStatus === 'succeeded' || $session->payment_status === 'paid') {
                    $order->update([
                        'payment_status' => 'paid',
                        'stripe_payment_intent_id' => $paymentIntentId,
                    ]);
                }
            }
        } elseif ($order->isAuthorized() && str_starts_with((string) $paymentIntentId, 'sim_')) {
            $requiresCapture = true;
        }

        // Dispatch to IWC if authorized or paid and not yet registered in IWC
        if (($order->isAuthorized() || $order->isPaid()) && empty($order->iwc_order_id)) {
            $iwcRes = $dispatcher->dispatch($order);

            if (!empty($iwcRes['success'])) {
                // IWC succeeded -> capture authorized funds now
                if ($requiresCapture && $paymentIntentId) {
                    $capRes = $stripeService->capturePaymentIntent($paymentIntentId);
                    if (!empty($capRes['success'])) {
                        $order->update(['payment_status' => 'paid']);
                    } else {
                        Log::critical("IWC order #{$order->iwc_order_id} created but Stripe capture failed for {$order->order_no}: " . ($capRes['message'] ?? ''));
                    }
                } elseif ($order->isAuthorized()) {
                    $order->update(['payment_status' => 'paid']);
                }
            } else {
                // IWC rejected -> void/cancel authorization immediately so customer is NOT charged!
                if ($requiresCapture && $paymentIntentId) {
                    $voidRes = $stripeService->cancelPaymentIntent($paymentIntentId);
                    if (!empty($voidRes['success'])) {
                        $order->update([
                            'payment_status' => 'voided',
                        ]);
                    }
                }
            }
        }

        $order->refresh();

        return view('customer.iwc.success', compact('order'));
    }

    /**
     * Manually retry transmitting a paid order to IWC API (applies variant whitelist automatically).
     */
    public function retryIwc($id, IwcOrderDispatcher $dispatcher)
    {
        $user = Auth::user();
        $effectiveCustomer = $user->getEffectiveCustomer();

        $order = IwcOrder::where('user_id', $effectiveCustomer->id)->findOrFail($id);

        if (!$order->isPaid()) {
            return back()->with('error', 'Ödemesi tamamlanmamış siparişler IWC sistemine iletilemez.');
        }

        if (!empty($order->iwc_order_id)) {
            return back()->with('info', "Bu sipariş zaten IWC sisteminde kayıtlı (#{$order->iwc_order_id}).");
        }

        $res = $dispatcher->dispatch($order);

        if (!empty($res['success'])) {
            return back()->with('success', "Sipariş IWC sistemine başarıyla iletildi (IWC No: #{$order->iwc_order_id}).");
        }

        return back()->with('error', 'IWC iletim hatası: ' . ($order->error_message ?? 'Bilinmeyen hata'));
    }

    /**
     * Refresh an existing IWC order's status from IWC API (to unlock voucher when confirmed).
     */
    public function refreshStatus($id, IwcOrderDispatcher $dispatcher)
    {
        $user = Auth::user();
        $effectiveCustomer = $user->getEffectiveCustomer();

        $order = IwcOrder::where('user_id', $effectiveCustomer->id)->findOrFail($id);

        $res = $dispatcher->refreshStatus($order);

        if (!empty($res['success'])) {
            return back()->with('success', "IWC durumu güncellendi: {$res['iwc_status']}");
        }

        return back()->with('error', $res['message'] ?? 'IWC durumu güncellenemedi.');
    }

    /**
     * Handle Stripe payment cancel
     */
    public function stripeCancel(Request $request, $orderNo)
    {
        $order = IwcOrder::where('order_no', $orderNo)->first();
        if ($order && $order->payment_status === 'pending') {
            $order->update([
                'payment_status' => 'failed',
                'error_message' => 'Ödeme kullanıcı tarafından iptal edildi.',
            ]);
        }

        return redirect()->route('customer.iwc.index')->with('error', 'Kredi kartı ile ödeme işlemi iptal edildi.');
    }

    /**
     * List all purchased IWC tour bookings
     */
    public function orders(Request $request)
    {
        $user = Auth::user();
        $effectiveCustomer = $user->getEffectiveCustomer();

        $search = trim((string) $request->query('search', ''));
        $status = $request->query('status');

        $query = IwcOrder::where('user_id', $effectiveCustomer->id)
            ->with(['product', 'branch'])
            ->orderBy('id', 'desc');

        if ($user->isBranchUser() && $user->branch_id) {
            $query->where('branch_id', $user->branch_id);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('order_no', 'like', "%{$search}%")
                  ->orWhere('product_name', 'like', "%{$search}%")
                  ->orWhere('customer_first_name', 'like', "%{$search}%")
                  ->orWhere('customer_last_name', 'like', "%{$search}%")
                  ->orWhere('customer_email', 'like', "%{$search}%");
            });
        }

        if ($status) {
            $query->where('payment_status', $status);
        }

        $orders = $query->paginate(15)->withQueryString();

        return view('customer.iwc.orders', compact('orders', 'effectiveCustomer', 'search', 'status'));
    }

    /**
     * Show order voucher details (JSON)
     */
    public function orderDetail($id)
    {
        $user = Auth::user();
        $effectiveCustomer = $user->getEffectiveCustomer();

        $order = IwcOrder::where('user_id', $effectiveCustomer->id)
            ->with('product')
            ->findOrFail($id);

        return response()->json([
            'status' => true,
            'is_voucher_ready' => $order->isVoucherReady(),
            'iwc_errors' => $order->getAllIwcErrors(),
            'order' => $order,
        ]);
    }
}
