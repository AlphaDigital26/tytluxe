<?php

namespace Tests\Feature;

use App\Filament\Resources\OfflineInvoices\Pages\CreateOfflineInvoice;
use App\Filament\Resources\OfflineInvoices\Pages\EditOfflineInvoice;
use App\Filament\Resources\OfflineInvoices\Pages\ListOfflineInvoices;
use App\Filament\Resources\OfflineInvoices\OfflineInvoiceActions;
use App\Mail\OfflineInvoiceMail;
use App\Models\Admin;
use App\Models\OfflineInvoice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

/** Invoices for hotels/flights the team books offline for customers. */
class OfflineInvoiceTest extends TestCase
{
    use RefreshDatabase;

    protected function admin(string $role = 'Super Admin'): Admin
    {
        return Admin::create(['name' => $role, 'email' => strtolower(str_replace(' ', '', $role)).'@example.com', 'password' => 'secret-pass', 'role' => $role, 'status' => 'Active']);
    }

    public function test_team_creates_a_hotel_invoice_with_totals_and_a_number(): void
    {
        $this->actingAs($this->admin(), 'admin');

        Livewire::test(CreateOfflineInvoice::class)
            ->fillForm([
                'type' => 'hotel',
                'invoice_date' => '2026-12-02',
                'customer_name' => 'Rahul Sharma',
                'customer_phone' => '9876543210',
                'customer_email' => 'rahul@gmail.com',
                'company_name' => 'Acme Pvt Ltd',
                'company_gstin' => '24abcde1234f1z5',
                'details.hotel_name' => 'Taj Lands End',
                'details.city' => 'Mumbai',
                'details.check_in' => '2026-12-20',
                'details.check_out' => '2026-12-23',
                'details.room_type' => 'Deluxe King',
                'details.rooms' => 1,
                'travellers' => [['name' => 'Rahul Sharma', 'kind' => 'Adult', 'ticket_no' => null]],
                'supplier_amount' => 30000,
                'supplier_taxes' => 3600,
                'markup_percent' => 10,
                'discount' => 500,
                'payment_status' => 'paid',
                'payment_mode' => 'upi',
                'payment_date' => '2026-12-02',
                'payment_reference' => 'UTR123',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $invoice = OfflineInvoice::firstOrFail();
        $this->assertSame('TYT/HTL/2026-27/0001', $invoice->number);
        // As the website: 10% of the hotel price WITH taxes (₹33,600) = ₹3,360;
        // 3 room-nights at ₹11,200 each (≥ ₹7,500) → 18% GST on it = ₹604.80.
        $this->assertEquals(3360, (float) $invoice->service_fee);
        $this->assertEquals(604.8, (float) $invoice->gst_amount);
        $this->assertEquals(37064.8, (float) $invoice->total); // 30000 + 3600 + 3360 + 604.80 − 500
        $this->assertEquals(37064.8, (float) $invoice->amount_paid);
        $this->assertSame('24ABCDE1234F1Z5', $invoice->company_gstin);
        $this->assertSame('2026-12-20', $invoice->travel_date->toDateString());

        $pdf = OfflineInvoiceActions::pdf($invoice);
        $this->assertStringStartsWith('%PDF', $pdf);

        $html = view('pdf.offline-invoice', ['invoice' => $invoice, 'company' => config('company')])->render();
        foreach (['TYT/HTL/2026-27/0001', 'Acme Pvt Ltd', '24ABCDE1234F1Z5', 'Taj Lands End', 'Deluxe King', 'INR 37,064.80', 'Room Charges', 'INR 30,000.00', 'Taxes &amp; Fees', 'INR 7,564.80', '1 Adult', 'Paid'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringNotContainsString('Service Fee', $html);
        // Management Fee lines appear only when the team types them, and
        // never change the total.
        $this->assertStringNotContainsString('Management Fee', $html);
        $invoice->update(['management_fee_line' => 1234, 'management_fee_tax_line' => 222.12]);
        $this->assertEquals(37064.8, (float) $invoice->fresh()->total);
        $html = view('pdf.offline-invoice', ['invoice' => $invoice->fresh(), 'company' => config('company')])->render();
        foreach (['Management Fee <span', 'INR 1,234.00', 'Management Fee Tax', 'INR 222.12', 'INR 37,064.80'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        // Hotels: Room Charges is exactly the typed hotel price; the ₹3,360
        // markup sits in Taxes & Fees (3,600 + 3,360 + 604.80).

        // The team sees the working step by step.
        $this->get("/tyt-console/offline-invoices/{$invoice->id}/edit")->assertOk()
            ->assertSee('how this price is worked out')
            ->assertSee('Amount we must receive')
            ->assertSee('is at or above ₹7,500', false);
    }

    public function test_invoices_issued_before_the_website_rules_keep_their_totals(): void
    {
        // Version 1 = issued before 2026-12-21: markup on base only, charges multiplied.
        $old = OfflineInvoice::create(['type' => 'hotel', 'invoice_date' => '2026-12-10', 'customer_name' => 'Old', 'details' => ['hotel_name' => 'X', 'check_in' => '2026-12-20', 'check_out' => '2026-12-23', 'rooms' => 1],
            'supplier_amount' => 30000, 'supplier_taxes' => 3600, 'markup_percent' => 10, 'discount' => 500, 'pricing_version' => 1]);
        $this->assertEquals(36640, (float) $old->total);

        // Re-saving (emailing, cancelling) never changes it.
        $old->update(['emailed_at' => now()]);
        $this->assertEquals(36640, (float) $old->fresh()->total);
    }

    public function test_flight_invoice_partly_paid_shows_balance_and_numbers_run_on(): void
    {
        OfflineInvoice::create(['type' => 'hotel', 'invoice_date' => '2026-12-01', 'customer_name' => 'First', 'details' => ['hotel_name' => 'X'], 'supplier_amount' => 100]);

        $invoice = OfflineInvoice::create([
            'type' => 'flight', 'invoice_date' => '2026-12-02', 'customer_name' => 'Asha Rao',
            'details' => ['trip_type' => 'return', 'from' => 'Delhi (DEL)', 'to' => 'Dubai (DXB)', 'departure_date' => '2027-01-10', 'return_date' => '2027-01-17', 'airline' => 'Emirates', 'flight_numbers' => 'EK 511', 'cabin' => 'Economy', 'pnr' => 'abc123'],
            'travellers' => [['name' => 'Asha Rao', 'kind' => 'Adult', 'ticket_no' => '176-1234567890'], ['name' => 'KABIR RAO (C)', 'DEL-DXB-DEL', 'kind' => 'Child', 'ticket_no' => '176-1234567891']],
            'supplier_amount' => 40000, 'supplier_taxes' => 8000, 'markup_per_passenger' => 750, // × 2 passengers = 1500
            'payment_status' => 'partly_paid', 'amount_paid' => 20000,
        ]);

        $this->assertSame('TYT/FLT/2026-27/0001', $invoice->number);
        $this->assertEquals(71.43, (float) $invoice->gst_amount); // flights: 5% GST inside the ₹1,500 markup
        $this->assertEquals(49500, (float) $invoice->total);
        $this->assertEquals(29500, $invoice->balanceDue());

        // ₹2,000 fare + ₹250 markup → customer pays ₹2,250 including GST.
        $this->assertEquals(2250, OfflineInvoice::calculate('flight', [], 2000, 0, null, 250, 0)['total']);

        // Emptied boxes save as 0 instead of failing on NOT NULL columns.
        $copy = $invoice->replicate(['number']);
        $copy->fill(['supplier_taxes' => null, 'discount' => null, 'payment_charges_percent' => null])->save();
        $this->assertEquals(0, (float) $copy->fresh()->supplier_taxes);

        // Payment charges, grossed up as on the website: 10% of 1,120 = 112
        // markup + 5.60 GST → 1,237.60 due; 1,237.60 ÷ 0.98 − 1,237.60 = 25.26.
        $withCharges = OfflineInvoice::calculate('hotel', ['check_in' => '2027-01-10', 'check_out' => '2027-01-11', 'rooms' => 1], 1000, 120, 10, 0, 0, 2);
        $this->assertEquals(25.26, $withCharges['paymentCharges']);
        $this->assertEquals(1000, $withCharges['basePrice']); // Room Charges = typed hotel price
        $this->assertEquals(262.86, $withCharges['taxesAndFees']); // 120 + 112 markup + 5.60 GST + 25.26
        $this->assertEquals(1262.86, $withCharges['total']);
        // Razorpay's 2% of all 1,262.86 is 25.26: we keep the full 1,237.60.
        $this->assertEqualsWithDelta(1237.6, $withCharges['total'] - $withCharges['total'] * 0.02, 0.01);
        // The founder's ₹4,524.47 example with 2.36%: customer pays 4,999.54 ÷ 0.9764.
        $this->assertEquals(5120.38, OfflineInvoice::calculate('hotel', ['rooms' => 1], 4524.47, 0, 10, 0, 0, 2.36)['total']);
        // Old invoices keep the multiplication (2% of 1,225).
        $this->assertEquals(24.5, OfflineInvoice::calculate('hotel', ['check_in' => '2027-01-10', 'check_out' => '2027-01-11', 'rooms' => 1], 1000, 120, 10, 0, 0, 2, version: 1)['paymentCharges']);

        $html = view('pdf.offline-invoice', ['invoice' => $invoice, 'company' => config('company')])->render();
        foreach (['Delhi (DEL)', 'Dubai (DXB)', 'Round trip', 'EK 511', 'ABC123', '176-1234567891', 'KABIR RAO (C)', 'DEL-DXB-DEL', 'Balance Due', 'INR 29,500.00', 'INR 41,428.57', 'INR 8,071.43', 'Partly paid'] as $text) {
            $this->assertStringContainsString($text, $html);
        }

        // A new financial year starts again at 0001.
        $this->assertSame('TYT/HTL/2026-27/0002', OfflineInvoice::nextNumber('2026-12-05', 'hotel'));
        $this->assertSame('TYT/FLT/2027-28/0001', OfflineInvoice::nextNumber('2027-04-01', 'flight'));
    }

    public function test_email_and_cancel(): void
    {
        Mail::fake();
        $this->actingAs($this->admin(), 'admin');
        $invoice = OfflineInvoice::create(['type' => 'hotel', 'invoice_date' => now(), 'customer_name' => 'Rahul', 'customer_email' => 'rahul@gmail.com', 'details' => ['hotel_name' => 'Taj'], 'supplier_amount' => 5000]);

        Livewire::test(EditOfflineInvoice::class, ['record' => $invoice->getRouteKey()])
            ->callAction('emailInvoice', ['to' => 'rahul@gmail.com']);
        Mail::assertSent(OfflineInvoiceMail::class, fn ($m) => $m->hasTo('rahul@gmail.com') && count($m->attachments()) === 1);
        $this->assertNotNull($invoice->fresh()->emailed_at);

        Livewire::test(EditOfflineInvoice::class, ['record' => $invoice->getRouteKey()])
            ->callAction('cancelInvoice', ['reason' => 'Trip cancelled'])
            ->assertRedirect(\App\Filament\Resources\OfflineInvoices\OfflineInvoiceResource::getUrl('view', ['record' => $invoice]));
        $invoice->refresh();
        $this->assertTrue($invoice->isCancelled());
        $this->assertStringContainsString('CANCELLED', view('pdf.offline-invoice', ['invoice' => $invoice, 'company' => config('company')])->render());

        // Cancelled: read-only, can't be emailed or cancelled again; never deleted.
        $this->get("/tyt-console/offline-invoices/{$invoice->id}/edit")->assertForbidden();
        Livewire::test(\App\Filament\Resources\OfflineInvoices\Pages\ViewOfflineInvoice::class, ['record' => $invoice->getRouteKey()])
            ->assertSee('was cancelled on')
            ->assertActionHidden('emailInvoice')->assertActionHidden('cancelInvoice')->assertActionHidden('edit')->assertActionVisible('downloadPdf');
        $this->assertFalse($this->admin('Operations')->can('update', $invoice));
        $this->assertFalse($this->admin('Finance')->can('delete', $invoice));
    }

    public function test_who_can_see_and_make_invoices(): void
    {
        $invoice = OfflineInvoice::create(['type' => 'hotel', 'invoice_date' => now(), 'customer_name' => 'Rahul', 'details' => ['hotel_name' => 'Taj'], 'supplier_amount' => 5000]);

        // Support: can look and download, not make or change.
        $this->actingAs($this->admin('Support'), 'admin');
        $this->get('/tyt-console/offline-invoices')->assertOk()->assertSee($invoice->number)->assertDontSee('offline-invoices/create');
        $this->get('/tyt-console/offline-invoices/create')->assertForbidden();
        $this->get("/tyt-console/offline-invoices/{$invoice->id}")->assertOk();
        $this->get("/tyt-console/offline-invoices/{$invoice->id}/edit")->assertForbidden();

        // Content: no access (refused or sent away, never shown).
        $this->actingAs($this->admin('Content'), 'admin');
        $this->assertContains($this->get('/tyt-console/offline-invoices')->status(), [302, 403]);
        $this->assertFalse($this->admin('Analyst')->can('viewAny', OfflineInvoice::class));

        $this->actingAs($this->admin('Finance'), 'admin');
        Livewire::test(ListOfflineInvoices::class)->assertSee('New offline invoice');
    }
}
