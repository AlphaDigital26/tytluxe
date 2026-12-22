<?php

namespace App\Models;

use App\Support\InvoiceNumber;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * An invoice for a hotel or flight the team booked offline for a customer.
 *
 * Money (same rules as the website):
 *   supplier_amount = hotel/airline base price (without their taxes)
 *   supplier_taxes  = hotel/airline taxes
 *   markup          = hotels: markup_percent % of the hotel's price WITH its
 *                     taxes (base + taxes, as the website marks up TripJack's
 *                     totalPrice); flights: a ₹ amount INCLUDING its 5% GST —
 *                     stored in service_fee
 *   GST on markup   = flights 5% (inside the amount); hotels 5% when the
 *                     hotel's price (base + taxes) per room-night is below
 *                     ₹7,500, 18% at or above (HotelPricingService's slab)
 *   payment_charges = Razorpay / card / UPI charges passed on to the customer,
 *                     grossed up like the website: due ÷ (1 − %) − due, so
 *                     after Razorpay takes its % of the whole payment we still
 *                     receive everything due
 * pricing_version 1 = invoices issued before 2026-12-21 (markup on base only,
 * slab after markup, charges = due × %); kept so their totals never change.
 *   total = base + taxes + markup + GST + payment charges − discount
 * Flights: the guest's invoice shows Base Price (base + markup) and Taxes & Fees
 * (taxes + GST + payment charges).
 * Hotels: Room Charges is exactly the hotel price the team typed; the markup
 * sits inside Taxes & Fees (taxes + markup + GST + payment charges), as on
 * the website's hotel invoice.
 * Numbers run per type and financial year: TYT/HTL/2026-27/0001 (hotels), TYT/FLT/2026-27/0001 (flights).
 */
class OfflineInvoice extends Model
{
    protected $guarded = [];

    protected $casts = [
        'invoice_date' => 'date',
        'travel_date' => 'date',
        'payment_date' => 'date',
        'details' => 'array',
        'travellers' => 'array',
        'supplier_amount' => 'decimal:2',
        'supplier_taxes' => 'decimal:2',
        'payment_charges_percent' => 'decimal:2',
        'payment_charges' => 'decimal:2',
        'management_fee_line' => 'decimal:2',
        'management_fee_tax_line' => 'decimal:2',
        'markup_percent' => 'decimal:2',
        'markup_per_passenger' => 'decimal:2',
        'service_fee' => 'decimal:2',
        'gst_rate' => 'decimal:2',
        'gst_amount' => 'decimal:2',
        'discount' => 'decimal:2',
        'total' => 'decimal:2',
        'amount_paid' => 'decimal:2',
        'cancelled_at' => 'datetime',
        'emailed_at' => 'datetime',
    ];

    public const PAYMENT_MODES = [
        'upi' => 'UPI',
        'bank_transfer' => 'Bank transfer (NEFT/RTGS/IMPS)',
        'card' => 'Card',
        'cash' => 'Cash',
        'cheque' => 'Cheque',
        'razorpay_link' => 'Razorpay payment link',
    ];

    protected static function booted(): void
    {
        static::saving(function (OfflineInvoice $invoice) {
            // An emptied amount box means ₹0 / 0%: these columns can't be NULL.
            foreach (['supplier_amount', 'supplier_taxes', 'discount', 'payment_charges_percent'] as $col) {
                if ($invoice->{$col} === null || $invoice->{$col} === '') {
                    $invoice->{$col} = 0;
                }
            }
            // Flights: markup is typed per passenger; the booking's total markup is that × passengers.
            if ($invoice->type === 'flight' && $invoice->markup_per_passenger !== null) {
                $invoice->service_fee = round((float) $invoice->markup_per_passenger * self::passengerCount($invoice->travellers), 2);
            }
            $t = self::calculate($invoice->type, $invoice->details ?? [], (float) $invoice->supplier_amount, (float) $invoice->supplier_taxes,
                $invoice->markup_percent !== null ? (float) $invoice->markup_percent : null, (float) $invoice->service_fee, (float) $invoice->discount, (float) $invoice->payment_charges_percent,
                (int) ($invoice->pricing_version ?? 2));
            $invoice->payment_charges = $t['paymentCharges'];
            $invoice->service_fee = $t['markup'];
            $invoice->gst_rate = $t['gstRate'];
            $invoice->gst_amount = $t['gst'];
            $invoice->total = $t['total'];
            $invoice->travel_date = $invoice->type === 'flight'
                ? ($invoice->details['departure_date'] ?? null)
                : ($invoice->details['check_in'] ?? null);
            if ($invoice->payment_status === 'paid') {
                $invoice->amount_paid = $t['total'];
            } elseif ($invoice->payment_status === 'unpaid') {
                $invoice->amount_paid = 0;
            }
        });

        // Number given once, inside a lock, so two staff saving at once
        // never get the same number.
        static::creating(function (OfflineInvoice $invoice) {
            if (blank($invoice->number)) {
                $invoice->number = self::nextNumber($invoice->invoice_date ?? now(), $invoice->type);
            }
        });
    }

    /** Passengers on the invoice (named travellers), at least 1. */
    public static function passengerCount(?array $travellers): int
    {
        return max(1, collect($travellers ?? [])->filter(fn ($t) => filled($t['name'] ?? null))->count());
    }

    /** Hotel GST slab on the markup (HotelPricingService): per room-night price. */
    public const HOTEL_GST_THRESHOLD = 7500.0;

    /**
     * Everything the invoice needs, from what the team typed.
     *
     * @return array{markup: float, gstRate: float, gst: float, total: float, basePrice: float, taxesAndFees: float, paymentCharges: float, roomNights: int, markupOn: float, perRoomNight: float, due: float}
     */
    public static function calculate(?string $type, array $details, float $base, float $taxes, ?float $markupPercent, float $markupAmount, float $discount, float $paymentChargesPercent = 0, int $version = 2): array
    {
        $base = max(0, $base);
        $pct = min(100, max(0, $paymentChargesPercent));
        $taxes = max(0, $taxes);
        $roomNights = 1;

        // Version 2, as on the website: Razorpay takes its % from what the
        // customer PAYS, so the charge is grossed up — amount ÷ (1 − 2.36%)
        // — never amount × 2.36%, which leaves us short. Version 1 (invoices
        // issued before 2026-12-21) keeps the old multiplication.
        $chargesOn = fn (float $amount) => $amount <= 0 || $pct <= 0 ? 0.0
            : ($version >= 2 ? round($amount / (1 - min(99.99, $pct) / 100) - $amount, 2) : round($amount * $pct / 100, 2));

        if ($type === 'flight') {
            // Flight markup is typed GST-inclusive: ₹250 = ₹238.10 markup + ₹11.90 GST.
            $entered = round(max(0, $markupAmount), 2);
            $gstRate = 5.0;
            $gst = round($entered - $entered / (1 + $gstRate / 100), 2);
            $net = round($entered - $gst, 2);
            $due = round(max(0, $base + $taxes + $entered - max(0, $discount)), 2);
            $charges = $chargesOn($due);

            return [
                'markup' => $entered,
                'gstRate' => $gstRate,
                'gst' => $gst,
                'basePrice' => round($base + $net, 2),
                'taxesAndFees' => round($taxes + $gst + $charges, 2),
                'paymentCharges' => $charges,
                'total' => round($base + $taxes + $entered + $charges - max(0, $discount), 2),
                'roomNights' => 1,
                'markupOn' => round($base + $taxes, 2),
                'perRoomNight' => round($base + $taxes, 2),
                'due' => $due,
            ];
        } else {
            $nights = (! empty($details['check_in']) && ! empty($details['check_out']))
                ? max(1, (int) Carbon::parse($details['check_in'])->diffInDays(Carbon::parse($details['check_out']))) : 1;
            $roomNights = max(1, (int) ($details['rooms'] ?? 1)) * $nights;
            if ($version >= 2) {
                // As HotelPricingService: the markup is a % of the hotel's
                // full price (taxes included — TripJack's totalPrice), and the
                // 5%/18% slab is that price per room-night, before any markup.
                $markupOn = $base + $taxes;
                $markup = round($markupOn * max(0, (float) $markupPercent) / 100, 2);
                $gstRate = $markupOn / $roomNights < self::HOTEL_GST_THRESHOLD ? 5.0 : 18.0;
            } else {
                $markupOn = $base;
                $markup = round($base * max(0, (float) $markupPercent) / 100, 2);
                $gstRate = ($base + $markup) / $roomNights < self::HOTEL_GST_THRESHOLD ? 5.0 : 18.0;
            }
        }

        $gst = round($markup * $gstRate / 100, 2);
        $due = round(max(0, $base + $markup + $taxes + $gst - max(0, $discount)), 2);
        $charges = $chargesOn($due);
        // Hotels: Room Charges = the typed hotel price; markup in Taxes & Fees.
        $basePrice = round($base, 2);
        $taxesAndFees = round($taxes + $markup + $gst + $charges, 2);

        return [
            'markup' => $markup,
            'gstRate' => $gstRate,
            'gst' => $gst,
            'basePrice' => $basePrice,
            'taxesAndFees' => $taxesAndFees,
            'paymentCharges' => $charges,
            'total' => round($basePrice + $taxesAndFees - max(0, $discount), 2),
            'roomNights' => $roomNights,
            'markupOn' => round($markupOn, 2),
            'perRoomNight' => round(($base + $taxes) / $roomNights, 2),
            'due' => $due,
        ];
    }

    /** Base Price and Taxes & Fees as printed on the guest's invoice. */
    public function basePrice(): float
    {
        if ($this->type !== 'flight') {
            return round((float) $this->supplier_amount, 2);
        }
        // Flights store the markup GST-inclusive, so take its GST back out.
        return round((float) $this->supplier_amount + (float) $this->service_fee - (float) $this->gst_amount, 2);
    }

    public function taxesAndFees(): float
    {
        $markup = $this->type === 'flight' ? 0 : (float) $this->service_fee;

        return round((float) $this->supplier_taxes + $markup + (float) $this->gst_amount + (float) $this->payment_charges, 2);
    }

    /**
     * "Room Charges" / "Air Fare" and "Taxes & Fees" lines on the invoice.
     * No separate management fee: it is part of the team's markup.
     */
    public function chargesLine(): float
    {
        return $this->basePrice();
    }

    public function taxesLine(): float
    {
        return $this->taxesAndFees();
    }

    /** Indian financial year of a date, e.g. 2026-27 (April to March). */
    public static function financialYear(Carbon|\DateTimeInterface|string $date): string
    {
        return InvoiceNumber::financialYear($date);
    }

    /**
     * Hotels and flights number separately: TYT/HTL/2026-27/0001, TYT/FLT/2026-27/0001.
     * The series is shared with online bookings (App\Support\InvoiceNumber).
     */
    public static function nextNumber(Carbon|\DateTimeInterface|string $date, ?string $type = 'hotel'): string
    {
        return InvoiceNumber::next($date, $type);
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    public function balanceDue(): float
    {
        return round(max(0, (float) $this->total - (float) $this->amount_paid), 2);
    }

    /** "Invoice-TYT-HTL-2026-27-0001.pdf" */
    public function fileName(): string
    {
        return 'Invoice-'.str_replace('/', '-', $this->number).'.pdf';
    }

    public function createdBy()
    {
        return $this->belongsTo(Admin::class, 'created_by');
    }
}
