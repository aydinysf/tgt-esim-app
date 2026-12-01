<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class IwcOrder extends Model
{
    use HasFactory;

    protected $table = 'iwc_orders';

    protected $fillable = [
        'order_no',
        'user_id',
        'branch_id',
        'iwc_product_id',
        'product_name',
        'product_variant_id',
        'variant_label',
        'quantity',
        'service_date',
        'customer_first_name',
        'customer_last_name',
        'customer_email',
        'customer_phone',
        'hotel_name',
        'required_data',
        'total_amount',
        'currency',
        'payment_method',
        'payment_status',
        'stripe_session_id',
        'stripe_payment_intent_id',
        'refund_id',
        'refunded_at',
        'expired_at',
        'iwc_order_id',
        'iwc_order_status',
        'iwc_response_data',
        'error_message',
        'iwc_errors',
    ];

    protected $casts = [
        'required_data' => 'array',
        'iwc_response_data' => 'array',
        'iwc_errors' => 'array',
        'total_amount' => 'decimal:2',
        'quantity' => 'integer',
        'refunded_at' => 'datetime',
        'expired_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function product()
    {
        return $this->belongsTo(IwcProduct::class, 'iwc_product_id', 'id');
    }

    public function isPaid(): bool
    {
        return $this->payment_status === 'paid';
    }

    public function isAuthorized(): bool
    {
        return $this->payment_status === 'authorized';
    }

    public function isPendingPayment(): bool
    {
        return $this->payment_status === 'pending';
    }

    public function isRefunded(): bool
    {
        return $this->payment_status === 'refunded';
    }

    public function isVoided(): bool
    {
        return $this->payment_status === 'voided';
    }

    public function isExpired(): bool
    {
        return $this->payment_status === 'expired';
    }

    public function isIwcConfirmed(): bool
    {
        return !empty($this->iwc_order_id)
            && in_array(strtolower((string) $this->iwc_order_status), ['confirmed', 'completed', 'approved'], true);
    }

    public function isVoucherReady(): bool
    {
        return $this->isPaid() && $this->isIwcConfirmed();
    }

    /**
     * Return full list of IWC error strings for UI display.
     */
    public function getAllIwcErrors(): array
    {
        if (is_array($this->iwc_errors) && !empty($this->iwc_errors['details'])) {
            return $this->iwc_errors['details'];
        }

        if (is_array($this->iwc_response_data)) {
            $extracted = \App\Services\IwcOrderValidator::extractIwcErrors($this->iwc_response_data);
            if (!empty($extracted['details'])) {
                return $extracted['details'];
            }
        }

        return $this->error_message ? [$this->error_message] : [];
    }
}
