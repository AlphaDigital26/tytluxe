<?php

namespace Tests\Feature;

use App\Support\FareLabel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Like TripJack's portal: one fare per fare type on a flight (the cheapest),
 * and OFFER_FARE_WITH_PNR is called "Instant Offer Fare".
 */
class FlightFareTypeDedupeTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_the_cheapest_fare_of_each_type_is_shown_with_portal_names(): void
    {
        $date = now()->addDays(40)->toDateString();
        $fare = fn (string $id, float $tf, string $type) => ['id' => $id, 'fareIdentifier' => $type, 'fd' => ['ADULT' => ['fC' => ['TF' => $tf, 'BF' => $tf - 800, 'TAF' => 800], 'rT' => 0, 'cc' => 'ECONOMY']]];

        Http::fake(['*/air-search-all' => Http::response(['status' => ['success' => true], 'searchResult' => ['tripInfos' => ['ONWARD' => [[
            'sI' => [['id' => '1', 'fD' => ['aI' => ['code' => '6E', 'name' => 'IndiGo'], 'fN' => '968'], 'da' => ['code' => 'STV'], 'aa' => ['code' => 'CCU'],
                'dt' => $date.'T20:10', 'at' => $date.'T22:30', 'duration' => 140, 'stops' => 0, 'sN' => 0]],
            'totalPriceList' => [
                $fare('FARE-OFFER-9705', 9705, 'OFFER_FARE_WITH_PNR'),
                $fare('FARE-OFFER-9250', 9250, 'OFFER_FARE_WITH_PNR'),
                $fare('FARE-OFFER-9649', 9649, 'OFFER_FARE_WITH_PNR'),
                $fare('FARE-PUB-9742', 9742, 'PUBLISHED'),
            ],
        ]]]]])]);

        $this->get(route('flights.search', ['from' => 'STV', 'to' => 'CCU', 'depart_date' => $date, 'adults' => 1, 'trip_type' => 'oneway', 'cabin_class' => 'ECONOMY', 'fare_type' => 'REGULAR']))
            ->assertOk()
            ->assertSee('FARE-OFFER-9250')
            ->assertSee('FARE-PUB-9742')
            ->assertDontSee('FARE-OFFER-9649')
            ->assertDontSee('FARE-OFFER-9705')
            ->assertSee('Instant Offer Fare')
            ->assertDontSee('Offer Fare With Pnr');
    }

    public function test_fare_names(): void
    {
        $this->assertSame('Instant Offer Fare', FareLabel::for('OFFER_FARE_WITH_PNR'));
        $this->assertSame('Instant Offer Fare', FareLabel::withFare('OFFER_FARE_WITH_PNR'));
        $this->assertSame('Published Fare', FareLabel::withFare('PUBLISHED'));
        $this->assertSame('Flex Fare', FareLabel::withFare('TJ_FLEX'));
        $this->assertSame('NDC Xpress Promo', FareLabel::for('NDC_XPRESS_PROMO'));
    }
}
