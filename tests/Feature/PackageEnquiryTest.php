<?php

namespace Tests\Feature;

use App\Mail\PackageEnquiryMail;
use App\Models\Enquiry;
use App\Models\Package;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PackageEnquiryTest extends TestCase
{
    use RefreshDatabase;

    protected function package(): Package
    {
        return Package::create(['title' => 'Kerala Escape', 'slug' => 'kerala-enq', 'description' => 'x', 'tour_type' => 'group', 'duration_nights' => 5, 'price_from' => 34999, 'is_active' => true]);
    }

    public function test_package_page_offers_the_enquiry_form_not_online_booking(): void
    {
        config(['company.package_online_booking' => false]);
        $package = $this->package();

        $this->get(route('package.details', $package->slug))
            ->assertOk()
            ->assertSee('Send Enquiry')
            ->assertSee('id="pdEnqForm"', false)
            ->assertSee('wa.me\/919875073788', false)
            ->assertDontSee('Book Now');
    }

    public function test_enquiry_is_saved_and_the_team_is_emailed(): void
    {
        Mail::fake();
        $package = $this->package();

        $this->postJson(route('enquiries.store'), [
            'vertical' => 'package',
            'reference_id' => $package->id,
            'name' => 'Asha Rao',
            'phone' => '+91 98765 43210',
            'email' => 'asha@example.com',
            'checkin' => today()->addDays(30)->toDateString(),
            'guest_data' => json_encode([['adults' => 2, 'children' => [null]]]),
            'rooms_summary' => 'Travellers: 2 Adults, 1 Child',
            'message' => 'Honeymoon',
        ])->assertOk()->assertJsonPath('success', true)->assertJsonStructure(['reference']);

        $enquiry = Enquiry::sole();
        $this->assertSame('package', $enquiry->vertical);
        $this->assertSame(2, (int) $enquiry->pax_adults);
        $this->assertSame(1, (int) $enquiry->pax_children);
        $this->assertStringContainsString('Honeymoon', $enquiry->notes);

        Mail::assertQueued(PackageEnquiryMail::class, fn ($m) => $m->hasTo(config('services.booking_emails.team_copy')));
        $this->assertStringContainsString('Kerala Escape', (new PackageEnquiryMail($enquiry))->render());
    }

    public function test_enquiry_needs_a_valid_phone(): void
    {
        Mail::fake();
        $package = $this->package();

        $this->postJson(route('enquiries.store'), [
            'vertical' => 'package', 'reference_id' => $package->id, 'name' => 'Asha', 'phone' => 'abc',
        ])->assertStatus(422);

        $this->assertSame(0, Enquiry::count());
        Mail::assertNothingQueued();
    }
}
