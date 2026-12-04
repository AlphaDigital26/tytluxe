<?php

namespace App\Support;

use App\Models\Booking;
use Illuminate\Database\Eloquent\Builder;

/**
 * Plain-English status for a travel insurance booking, for the admin's
 * Insurance Policies screens, with a "what should I do?" hint (same idea as
 * CabBookingStatus).
 */
class InsuranceBookingStatus
{
    /**
     * @return array{key: string, label: string, color: string, help: string}
     */
    public static function for(Booking $booking): array
    {
        $key = self::key($booking);

        return ['key' => $key] + self::META[$key];
    }

    public static function key(Booking $booking): string
    {
        return match (true) {
            $booking->status === 'failed_needs_review' && $booking->manual_refund_due_at !== null => 'failed_refund_due',
            $booking->status === 'failed_needs_review' => 'needs_review',
            $booking->status === 'cancelled' && $booking->manual_refund_due_at !== null => 'cancelled_refund_due',
            $booking->manual_refund_due_at !== null => 'refund_due',
            $booking->status === 'cancelled' => 'cancelled',
            $booking->status === 'confirmed' && $booking->cancellation_requested_at !== null => 'cancelling',
            $booking->status === 'confirmed' && $booking->check_out && \Illuminate\Support\Carbon::parse($booking->check_out)->endOfDay()->isPast() => 'expired',
            $booking->status === 'confirmed' => 'confirmed',
            $booking->status === 'refunded' => 'refunded',
            $booking->status === 'payment_failed' => 'payment_failed',
            $booking->paymentAbandoned() => 'left_without_paying',
            default => 'awaiting_payment',
        };
    }

    /** As a query, for the "Needs your attention" tab and the menu badge. */
    public static function applyNeedsAttention(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q
            ->where('status', 'failed_needs_review')
            ->orWhereNotNull('manual_refund_due_at')
            ->orWhere(fn (Builder $q) => $q->where('status', 'confirmed')->whereNotNull('cancellation_requested_at')));
    }

    /** @return array<string, string> */
    public static function filterOptions(): array
    {
        return [
            'confirmed' => 'Issued',
            'pending_payment' => 'Waiting for payment',
            'payment_failed' => 'Payment failed',
            'failed_needs_review' => 'Needs your attention',
            'cancelled' => 'Cancelled',
            'refunded' => 'Not issued, money refunded',
        ];
    }

    protected const META = [
        'confirmed' => [
            'label' => 'Issued',
            'color' => 'success',
            'help' => 'Paid by the guest and issued by the insurer (paid from your TripJack wallet). The guest can download each traveller\'s certificate from their booking page. Nothing to do.',
        ],
        'expired' => [
            'label' => 'Cover ended',
            'color' => 'success',
            'help' => 'The cover period is over. Nothing to do.',
        ],
        'cancelling' => [
            'label' => 'Cancellation in progress',
            'color' => 'warning',
            'help' => 'A cancellation was sent to TripJack but its answer is not known. Check the policy in TripJack\'s TripSafe bookings. Once it is cancelled, refund the guest from the Razorpay dashboard and click "Record manual refund".',
        ],
        'cancelled' => [
            'label' => 'Cancelled',
            'color' => 'gray',
            'help' => 'Cancelled, and any refund due has been paid back to the guest.',
        ],
        'cancelled_refund_due' => [
            'label' => 'Cancelled, refund needs action',
            'color' => 'danger',
            'help' => 'The policy was cancelled but the refund could not be paid automatically. Refund the guest from the Razorpay dashboard (the amount is in the notes), then click "Record manual refund".',
        ],
        'refund_due' => [
            'label' => 'Refund needs action',
            'color' => 'danger',
            'help' => 'A payment could not be refunded automatically. Read the notes, refund the guest from the Razorpay dashboard, then click "Record manual refund".',
        ],
        'failed_refund_due' => [
            'label' => 'Not issued, refund needs action',
            'color' => 'danger',
            'help' => 'The policy could not be issued, and the automatic refund to the guest also failed. Refund the guest from the Razorpay dashboard (the amount is in the notes below), then click "Record manual refund".',
        ],
        'needs_review' => [
            'label' => 'Needs your attention',
            'color' => 'danger',
            'help' => 'The guest has paid, but TripJack did not answer while issuing the policy, so we don\'t know if it went through. Read the notes and click "Check status with TripJack". If TripJack has no issued policy, refund the guest from the Razorpay dashboard.',
        ],
        'refunded' => [
            'label' => 'Not issued, money refunded',
            'color' => 'gray',
            'help' => 'TripJack could not issue the policy, so the guest\'s payment was refunded in full automatically. The notes say why.',
        ],
        'payment_failed' => [
            'label' => 'Payment failed',
            'color' => 'gray',
            'help' => 'The guest\'s payment did not go through. No policy was bought and no money was taken.',
        ],
        'left_without_paying' => [
            'label' => 'Left without paying',
            'color' => 'gray',
            'help' => 'The guest reached the payment page over an hour ago and did not pay. Nothing was bought. Nothing to do.',
        ],
        'awaiting_payment' => [
            'label' => 'Waiting for payment',
            'color' => 'gray',
            'help' => 'The guest started buying a policy but has not paid. Nothing is bought from TripJack yet.',
        ],
    ];
}
