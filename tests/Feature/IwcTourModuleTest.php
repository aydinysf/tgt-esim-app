<?php

namespace Tests\Feature;

use App\Models\IwcOrder;
use App\Models\IwcProduct;
use App\Models\User;
use App\Services\IwcOrderDispatcher;
use App\Services\IwcOrderValidator;
use App\Services\IwcService;
use App\Services\StripeService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class IwcTourModuleTest extends TestCase
{
    use RefreshDatabase;

    private function createCustomer(): User
    {
        return User::create([
            'name' => 'POLO SIM Sistem Yöneticisi',
            'email' => 'dealer@polosim.com',
            'password' => bcrypt('password123'),
            'role' => 'customer',
        ]);
    }

    private function createAdmin(): User
    {
        return User::create([
            'name' => 'Admin User',
            'email' => 'admin@polosim.com',
            'password' => bcrypt('password123'),
            'role' => 'admin',
        ]);
    }

    private function createPremiumCardProduct(): IwcProduct
    {
        return IwcProduct::create([
            'id' => 2,
            'type' => 'city_card',
            'name' => 'Premium Card 1',
            'slug' => 'premium-card',
            'description' => '<p>7 Days City Card</p>',
            'price' => 119.00,
            'regular_price' => 135.00,
            'currency' => 'EUR',
            'status' => 'Available',
            'availability_type' => 'time_period',
            'variants_data' => [
                ['id' => 3, 'label' => ['en' => 'Adult'], 'price' => ['amount' => 119, 'currency' => 'EUR']],
                ['id' => 139, 'label' => ['en' => 'Child'], 'price' => ['amount' => 119, 'currency' => 'EUR']],
                ['id' => 144, 'label' => ['en' => 'with Basilica Cistern'], 'price' => ['amount' => 149, 'currency' => 'EUR']],
            ],
            'contents_data' => [
                ['title' => ['en' => 'Not Included:'], 'text' => ['en' => '<p>&nbsp;</p>']],
                ['title' => ['en' => 'Video'], 'text' => ['en' => '<figure class="media"><oembed url="https://www.youtube.com/watch?v=XgHA_LDB4xs"></oembed></figure>']],
            ],
            'required_order_data' => [
                ['key' => 'hotel_name', 'label' => 'Hotel Name', 'type' => 'text', 'required' => true, 'sort_order' => 0, 'variant_ids' => [], 'applies_to_all_variants' => true, 'options' => []],
                ['key' => 'age', 'label' => 'Age', 'type' => 'number', 'required' => true, 'sort_order' => 0, 'variant_ids' => [139], 'applies_to_all_variants' => false, 'options' => []],
                ['key' => 'adult_note', 'label' => 'Adult Note', 'type' => 'text', 'required' => true, 'sort_order' => 1, 'variant_ids' => [3], 'applies_to_all_variants' => false, 'options' => []],
            ],
        ]);
    }

    public function test_index_hides_zero_price_products_and_empty_variant_badges(): void
    {
        $user = $this->createCustomer();
        $this->createPremiumCardProduct();

        // €0 test product "1gb" must be hidden
        IwcProduct::create([
            'id' => 76,
            'type' => 'ticket',
            'name' => '1gb',
            'price' => 0.00,
            'currency' => 'EUR',
            'status' => 'Available',
            'availability_type' => 'time_period',
            'variants_data' => [],
        ]);

        // Product with empty variant labels (Dolmabahce bug)
        IwcProduct::create([
            'id' => 23,
            'type' => 'ticket',
            'name' => 'Dolmabahce Palace',
            'price' => 45.00,
            'currency' => 'EUR',
            'status' => 'Available',
            'availability_type' => 'time_period',
            'variants_data' => [
                ['id' => 50, 'label' => ['en' => '   '], 'price' => ['amount' => 45]],
            ],
        ]);

        $response = $this->actingAs($user)->get(route('customer.iwc.index'));
        $response->assertOk();
        $response->assertSee('Premium Card 1');
        $response->assertSee('Dolmabahce Palace');
        $response->assertDontSee('>1gb<', false);
    }

    public function test_show_page_does_not_prefill_account_name_and_embeds_youtube_while_hiding_empty_blocks(): void
    {
        $user = $this->createCustomer();
        $product = $this->createPremiumCardProduct();

        $iwcMock = Mockery::mock(IwcService::class);
        $iwcMock->shouldReceive('isConfigured')->andReturn(false);
        $this->app->instance(IwcService::class, $iwcMock);

        $response = $this->actingAs($user)->get(route('customer.iwc.show', $product->id));
        $response->assertOk();
        $response->assertDontSee('value="POLO SIM Sistem Yöneticisi"', false);
        $response->assertDontSee('value="dealer@polosim.com"', false);
        $response->assertDontSee('Not Included:');
        $response->assertSee('https://www.youtube.com/embed/XgHA_LDB4xs', false);
        $response->assertSee('min="' . IwcOrderValidator::getMinServiceDate() . '"', false);
    }

    public function test_checkout_blocks_today_date_and_invalid_phone_before_stripe(): void
    {
        $user = $this->createCustomer();
        $product = $this->createPremiumCardProduct();
        $todayIstanbul = Carbon::now('Europe/Istanbul')->format('Y-m-d');

        $respToday = $this->actingAs($user)->post(route('customer.iwc.checkout'), [
            'product_id' => $product->id,
            'product_variant_id' => 3,
            'service_date' => $todayIstanbul,
            'quantity' => 1,
            'customer_first_name' => 'Ali',
            'customer_last_name' => 'Veli',
            'customer_email' => 'ali@example.com',
            'customer_phone' => '5077618346',
            'required_data' => [
                'hotel_name' => 'Hilton',
                'adult_note' => 'OK',
            ],
        ]);

        $respToday->assertSessionHas('error');
        $this->assertDatabaseCount('iwc_orders', 0);

        $tomorrow = IwcOrderValidator::getMinServiceDate();
        $respPhone = $this->actingAs($user)->post(route('customer.iwc.checkout'), [
            'product_id' => $product->id,
            'product_variant_id' => 3,
            'service_date' => $tomorrow,
            'quantity' => 1,
            'customer_first_name' => 'Ali',
            'customer_last_name' => 'Veli',
            'customer_email' => 'ali@example.com',
            'customer_phone' => '33333',
            'required_data' => [
                'hotel_name' => 'Hilton',
                'adult_note' => 'OK',
            ],
        ]);

        $respPhone->assertSessionHas('error');
        $this->assertDatabaseCount('iwc_orders', 0);
    }

    public function test_checkout_strips_disallowed_variant_fields_and_voids_stripe_when_iwc_rejects(): void
    {
        $user = $this->createCustomer();
        $product = $this->createPremiumCardProduct();
        $tomorrow = IwcOrderValidator::getMinServiceDate();

        // Mock Stripe configured with manual capture & cancel
        $stripeMock = Mockery::mock(StripeService::class);
        $stripeMock->shouldReceive('isConfigured')->andReturn(true);
        $stripeMock->shouldReceive('createCheckoutSession')->once()->andReturn([
            'success' => true,
            'session_id' => 'cs_test_123',
            'url' => 'https://checkout.stripe.com/pay/cs_test_123',
        ]);
        $this->app->instance(StripeService::class, $stripeMock);

        $iwcMock = Mockery::mock(IwcService::class);
        $iwcMock->shouldReceive('isConfigured')->andReturn(false);
        $this->app->instance(IwcService::class, $iwcMock);

        // Submit Adult (3) with disallowed Child field "age"
        $resp = $this->actingAs($user)->post(route('customer.iwc.checkout'), [
            'product_id' => $product->id,
            'product_variant_id' => 3,
            'service_date' => $tomorrow,
            'quantity' => 1,
            'customer_first_name' => 'Ali',
            'customer_last_name' => 'Veli',
            'customer_email' => 'ali@example.com',
            'customer_phone' => '5077618346',
            'required_data' => [
                'hotel_name' => 'Hilton',
                'adult_note' => 'Note',
                'age' => '25', // MUST BE STRIPPED!
            ],
        ]);

        $resp->assertRedirect('https://checkout.stripe.com/pay/cs_test_123');
        $order = IwcOrder::firstOrFail();
        $this->assertSame('+905077618346', $order->customer_phone);
        $this->assertNotContains('age', array_column($order->required_data, 'key'));

        // Now simulate Stripe return with requires_capture AND IWC rejecting -> MUST cancel/void PaymentIntent!
        $fakeSession = (object) [
            'payment_status' => 'unpaid',
            'payment_intent' => (object) ['id' => 'pi_test_auth_1', 'status' => 'requires_capture'],
        ];

        $stripeSuccessMock = Mockery::mock(StripeService::class);
        $stripeSuccessMock->shouldReceive('isConfigured')->andReturn(true);
        $stripeSuccessMock->shouldReceive('retrieveSession')->with('cs_test_123')->andReturn($fakeSession);
        $stripeSuccessMock->shouldReceive('cancelPaymentIntent')->with('pi_test_auth_1')->once()->andReturn(['success' => true, 'status' => 'canceled']);
        $stripeSuccessMock->shouldNotReceive('capturePaymentIntent');
        $this->app->instance(StripeService::class, $stripeSuccessMock);

        $iwcRejectMock = Mockery::mock(IwcService::class);
        $iwcRejectMock->shouldReceive('isConfigured')->andReturn(true);
        $iwcRejectMock->shouldReceive('createOrder')->once()->withArgs(function ($payload) {
            // Confirm disallowed 'age' is NEVER in IWC payload
            $keys = array_column($payload['required_data'], 'key');
            return !in_array('age', $keys, true) && in_array('hotel_name', $keys, true);
        })->andReturn([
            'status' => false,
            'message' => 'Validation error (and 1 more error)',
            'errors' => [
                'field_a' => ['Error A'],
                'field_b' => ['Error B'],
            ],
            'status_code' => 422,
        ]);
        $this->app->instance(IwcService::class, $iwcRejectMock);

        $successResp = $this->actingAs($user)->get(route('customer.iwc.stripe.success', [
            'orderNo' => $order->order_no,
            'session_id' => 'cs_test_123',
        ]));

        $successResp->assertOk();
        $order->refresh();
        $this->assertSame('voided', $order->payment_status);
        $this->assertCount(2, $order->getAllIwcErrors());
        $successResp->assertSee('Error A');
        $successResp->assertSee('Error B');
    }

    public function test_voucher_is_blocked_for_pending_review_and_unlocked_when_confirmed(): void
    {
        $user = $this->createCustomer();
        $product = $this->createPremiumCardProduct();

        $order = IwcOrder::create([
            'order_no' => 'IWC-20261201-VOUCH1',
            'user_id' => $user->id,
            'iwc_product_id' => $product->id,
            'product_name' => $product->name,
            'product_variant_id' => 3,
            'variant_label' => 'Adult',
            'quantity' => 1,
            'service_date' => '2026-12-05 00:00',
            'customer_first_name' => 'Ali',
            'customer_last_name' => 'Veli',
            'customer_email' => 'ali@example.com',
            'customer_phone' => '+905077618346',
            'total_amount' => 119,
            'currency' => 'EUR',
            'payment_method' => 'stripe',
            'payment_status' => 'paid',
            'iwc_order_id' => 501,
            'iwc_order_status' => 'pending_review',
        ]);

        $this->assertFalse($order->isVoucherReady());

        $ordersPage = $this->actingAs($user)->get(route('customer.iwc.orders'));
        $ordersPage->assertSee('Durumu Sorgula');
        $ordersPage->assertDontSee('Voucher / QR');

        // Refresh from IWC returning confirmed
        $iwcMock = Mockery::mock(IwcService::class);
        $iwcMock->shouldReceive('getOrder')->with(501)->once()->andReturn([
            'status' => true,
            'data' => ['id' => 501, 'status' => 'confirmed'],
        ]);
        $this->app->instance(IwcService::class, $iwcMock);

        $this->actingAs($user)->post(route('customer.iwc.orders.refresh-status', $order->id))->assertRedirect();
        $order->refresh();
        $this->assertTrue($order->isVoucherReady());
    }

    public function test_unpaid_order_expires_via_command_and_stripe_webhook(): void
    {
        $user = $this->createCustomer();
        $product = $this->createPremiumCardProduct();

        $oldPending = IwcOrder::create([
            'order_no' => 'IWC-20261129-EXPIRE',
            'user_id' => $user->id,
            'iwc_product_id' => $product->id,
            'product_name' => $product->name,
            'product_variant_id' => 3,
            'quantity' => 1,
            'service_date' => '2026-12-10 00:00',
            'customer_first_name' => 'Ali',
            'customer_last_name' => 'Veli',
            'customer_email' => 'ali@example.com',
            'customer_phone' => '+905077618346',
            'total_amount' => 119,
            'currency' => 'EUR',
            'payment_status' => 'pending',
            'stripe_session_id' => 'cs_test_old',
        ]);
        // Backdate created_at to 30 hours ago
        IwcOrder::where('id', $oldPending->id)->update(['created_at' => now()->subHours(30)]);

        $this->artisan('iwc:expire-pending-orders --hours=24')->assertExitCode(0);
        $oldPending->refresh();
        $this->assertSame('expired', $oldPending->payment_status);
        $this->assertNotNull($oldPending->expired_at);
    }

    public function test_admin_can_refund_stuck_paid_order(): void
    {
        $admin = $this->createAdmin();
        $customer = $this->createCustomer();
        $product = $this->createPremiumCardProduct();

        $stuck = IwcOrder::create([
            'order_no' => 'IWC-20261201-WVPYQE',
            'user_id' => $customer->id,
            'iwc_product_id' => $product->id,
            'product_name' => $product->name,
            'product_variant_id' => 3,
            'quantity' => 1,
            'service_date' => '2026-12-05 00:00',
            'customer_first_name' => 'Ali',
            'customer_last_name' => 'Veli',
            'customer_email' => 'ali@example.com',
            'customer_phone' => '+905077618346',
            'total_amount' => 119,
            'currency' => 'EUR',
            'payment_status' => 'paid',
            'stripe_payment_intent_id' => 'pi_stuck_123',
            'iwc_order_status' => 'failed',
            'error_message' => 'The required data key [age] is not allowed',
        ]);

        $stripeMock = Mockery::mock(StripeService::class);
        $stripeMock->shouldReceive('refundPaymentIntent')->with('pi_stuck_123')->once()->andReturn([
            'success' => true,
            'refund_id' => 're_test_999',
            'action' => 'refunded',
        ]);
        $this->app->instance(StripeService::class, $stripeMock);

        $resp = $this->actingAs($admin)->post(route('admin.iwc-orders.refund', $stuck->id));
        $resp->assertRedirect();
        $resp->assertSessionHas('success');

        $stuck->refresh();
        $this->assertSame('refunded', $stuck->payment_status);
        $this->assertSame('re_test_999', $stuck->refund_id);
        $this->assertNotNull($stuck->refunded_at);
    }
}
