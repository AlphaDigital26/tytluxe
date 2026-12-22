<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    /** @use HasFactory<\Database\Factories\PaymentFactory> */
    use HasFactory;

    /** A payment the team received outside the website (cash, UPI, bank transfer). */
    public const METHOD_OFFLINE = 'offline';

    protected $fillable = [
        'booking_id', 'razorpay_order_id', 'razorpay_payment_id', 'razorpay_signature',
        'amount', 'currency', 'status', 'method', 'raw_response',
        'refund_amount', 'refund_reason', 'purpose',
    ];

    protected $casts = [
        'raw_response' => 'array',
    ];

    protected static function booted(): void
    {
        // The money is in: hotels and flights get their invoice number now.
        static::saved(function (Payment $payment) {
            // Only the booking's own payment: an add-on paid on an older booking
            // must not give it a different number from the invoice it already has.
            if (in_array($payment->status, Booking::PAID_PAYMENT_STATUSES, true) && in_array($payment->purpose, [null, 'booking'], true)) {
                $payment->booking?->assignInvoiceNumber();
            }
        });
    }

    public function booking() { return $this->belongsTo(Booking::class); }

    /** Received outside Razorpay, so it can never be refunded through Razorpay. */
    public function isOffline(): bool
    {
        return $this->method === self::METHOD_OFFLINE;
    }
}
