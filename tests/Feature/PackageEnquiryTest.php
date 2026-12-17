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
            ->assertSee('Get Quote')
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

    protected function enquire(Package $package, array $extra = [])
    {
        return $this->postJson(route('enquiries.store'), $extra + [
            'vertical' => 'package', 'reference_id' => $package->id,
            'name' => 'Asha Rao', 'phone' => '+91 98765 43210',
        ]);
    }

    public function test_switched_off_packages_cannot_be_enquired_or_downloaded(): void
    {
        Mail::fake();
        $package = $this->package();
        $package->update(['is_active' => false]);

        $this->enquire($package)->assertStatus(422);
        $this->postJson(route('enquiries.store'), ['vertical' => 'package', 'reference_id' => 999999, 'name' => 'A', 'phone' => '9876543210'])->assertStatus(422);
        $this->assertSame(0, Enquiry::count());

        $this->post(route('package.download.guest', $package->slug), ['name' => 'A', 'phone' => '9876543210', 'email' => 'a@gmail.com'])->assertNotFound();
        $this->actingAs(\App\Models\User::factory()->create())->get(route('package.download', $package->slug))->assertNotFound();
    }

    public function test_spam_trap_and_phone_limit(): void
    {
        Mail::fake();
        $package = $this->package();

        $this->enquire($package, ['website' => 'http://spam.example'])->assertOk();
        $this->assertSame(0, Enquiry::count());
        Mail::assertNothingQueued();

        for ($i = 0; $i < 5; $i++) {
            $this->enquire($package)->assertOk();
        }
        $this->enquire($package, ['phone' => '9876543210'])->assertStatus(429);
        $this->assertSame(5, Enquiry::count());
    }

    public function test_offer_code_goes_into_the_enquiry(): void
    {
        Mail::fake();
        $this->enquire($this->package(), ['offer_code' => 'holiday10', 'message' => str_repeat('x', 900)])->assertOk();
        $this->assertStringStartsWith('Offer code: HOLIDAY10', Enquiry::sole()->notes);
    }

    public function test_online_booking_routes_are_closed_when_switched_off(): void
    {
        config(['company.package_online_booking' => false]);
        $package = $this->package();
        $user = \App\Models\User::factory()->create();

        $this->actingAs($user)->get(route('package.checkout', $package->slug))->assertRedirect(route('package.details', $package->slug));
        $this->actingAs($user)->post(route('package.book', $package->slug), [])->assertRedirect(route('package.details', $package->slug));
    }

    public function test_package_page_shows_no_booking_amount_or_payment_cards_when_offline(): void
    {
        config(['company.package_online_booking' => false]);
        $package = $this->package();
        $package->update(['booking_amount' => 5000]);

        $this->get(route('package.details', $package->slug))->assertOk()
            ->assertSee('Final price on enquiry')
            ->assertDontSee('Booking Amount')
            ->assertDontSee('Paytm / UPI')
            ->assertDontSee('inclusive of all taxes');
    }

    public function test_my_trips_names_the_package_enquiry(): void
    {
        Mail::fake();
        $user = \App\Models\User::factory()->create();
        $package = $this->package();
        $this->actingAs($user);
        $this->enquire($package)->assertOk();

        $this->get('/history')->assertOk()->assertSee('Enquiry:')->assertSee('Kerala Escape')->assertSee('ENQ-');
    }

    public function test_booked_enquiry_lets_the_guest_review_after_the_trip(): void
    {
        $user = \App\Models\User::factory()->create();
        $package = $this->package();
        $enquiry = Enquiry::create(['user_id' => null, 'vertical' => 'package', 'reference_id' => $package->id, 'name' => 'A', 'phone' => '9876543210', 'email' => $user->email, 'travel_date_from' => today()->addDays(5), 'pax_adults' => 2, 'pax_children' => 0, 'source' => 'phone', 'status' => 'converted']);

        $this->assertFalse($package->canBeReviewedBy($user->id), 'not before the trip');
        $enquiry->update(['travel_date_from' => today()->subDay()]);
        $this->assertTrue($package->canBeReviewedBy($user->id));
        $enquiry->update(['status' => 'quoted']);
        $this->assertFalse($package->canBeReviewedBy($user->id), 'only when Booked');
    }

    public function test_admin_enquiries_list_shows_the_package(): void
    {
        Mail::fake();
        $package = $this->package();
        $this->enquire($package)->assertOk();
        $admin = \App\Models\Admin::create(['name' => 'Boss', 'email' => uniqid('s').'@example.com', 'password' => 'secret-pass', 'role' => 'Super Admin', 'status' => 'Active']);

        $this->actingAs($admin, 'admin')->get('/tyt-console/enquiries')->assertOk()->assertSee('Kerala Escape');
    }
}
