<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('iwc_orders', function (Blueprint $table) {
            $table->json('iwc_errors')->nullable()->after('error_message');
            $table->string('refund_id')->nullable()->after('stripe_payment_intent_id');
            $table->timestamp('refunded_at')->nullable()->after('refund_id');
            $table->timestamp('expired_at')->nullable()->after('refunded_at');
        });
    }

    public function down(): void
    {
        Schema::table('iwc_orders', function (Blueprint $table) {
            $table->dropColumn(['iwc_errors', 'refund_id', 'refunded_at', 'expired_at']);
        });
    }
};
