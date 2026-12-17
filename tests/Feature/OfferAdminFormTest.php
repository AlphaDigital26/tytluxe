<?php

namespace Tests\Feature;

use App\Filament\Resources\Offers\Pages\CreateOffer;
use App\Filament\Resources\Offers\Pages\EditOffer;
use App\Models\Admin;
use App\Models\Offer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** The admin offer form saves each kind of offer as picked, and can edit it again. */
class OfferAdminFormTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(Admin::create(['name' => 'Super Admin', 'email' => 'boss@example.com', 'password' => 'secret-pass', 'role' => 'Super Admin', 'status' => 'Active']), 'admin');
    }

    private function create(string $kind, array $data): Offer
    {
        $t = Livewire::test(CreateOffer::class)
            ->set('data.category_key', 'flights')
            ->set('data.offer_kind', $kind);
        foreach (array_merge([
            'title' => 'Sale', 'sort_order' => 1, 'promo_code' => 'SALE', 'flight_scope' => 'all',
            'valid_from' => now()->toDateString(), 'valid_to' => now()->addMonth()->toDateString(), 'is_active' => true,
        ], $data) as $k => $v) {
            $t->set("data.$k", $v);
        }
        $t->call('create')->assertHasNoErrors();

        return Offer::latest('id')->first();
    }

    public function test_upto_amount_offer_is_saved_as_a_set_amount_and_can_be_edited(): void
    {
        $offer = $this->create('upto_amt', ['discount_value' => 80, 'max_discount' => 100]);

        $this->assertTrue($offer->is_upto);
        $this->assertSame('fixed', $offer->discount_type);
        $this->assertSame('UP TO ₹100 OFF', $offer->discount_label);
        $this->assertSame(80.0, $offer->calculateAppliedDiscount(50000));

        Livewire::test(EditOffer::class, ['record' => $offer->getRouteKey()])
            ->assertSet('data.offer_kind', 'upto_amt')
            ->set('data.terms_and_conditions', '<p>T&amp;Cs</p>')
            ->call('save')
            ->assertHasNoErrors();
        $this->assertSame('fixed', $offer->fresh()->discount_type);
    }

    public function test_upto_percent_and_flat_offers_save_as_picked(): void
    {
        $upto = $this->create('upto_pct', ['discount_value' => 10, 'max_discount' => 2000]);
        $this->assertSame(['percentage', true], [$upto->discount_type, $upto->is_upto]);

        $flat = $this->create('flat', ['promo_code' => 'FLAT500', 'discount_type' => 'fixed', 'discount_value' => 500]);
        $this->assertSame(['fixed', false], [$flat->discount_type, $flat->is_upto]);
        $this->assertNull($flat->max_discount);
    }
}
