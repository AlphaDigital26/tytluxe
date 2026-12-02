<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Like TripJack: "Compare" and the date strip on one-way results only, not round trip or multi-city. */
class FlightResultsCompareTest extends TestCase
{
    use RefreshDatabase;

    private function itinerary(string $from, string $to, string $date, string $flightNo): array
    {
        $fare = fn (string $id, float $tf, string $type) => ['id' => $id, 'fareIdentifier' => $type, 'fd' => ['ADULT' => ['fC' => ['TF' => $tf, 'BF' => $tf - 800, 'TAF' => 800], 'rT' => 1, 'cc' => 'ECONOMY']]];

        return [
            'sI' => [['id' => '1', 'fD' => ['aI' => ['code' => '6E', 'name' => 'IndiGo'], 'fN' => $flightNo], 'da' => ['code' => $from], 'aa' => ['code' => $to],
                'dt' => $date.'T06:00', 'at' => $date.'T08:10', 'duration' => 130, 'stops' => 0, 'sN' => 0]],
            // Two fares, so Compare would normally be offered.
            'totalPriceList' => [$fare('P'.$flightNo.'A', 5000, 'PUBLISHED'), $fare('P'.$flightNo.'B', 6200, 'FLEXI')],
        ];
    }

    private function search(string $tripType): \Illuminate\Testing\TestResponse
    {
        $out = now()->addDays(30)->toDateString();
        $back = now()->addDays(33)->toDateString();
        $tripInfos = ['ONWARD' => [$this->itinerary('DEL', 'BOM', $out, '101')]];
        if ($tripType === 'return') {
            $tripInfos['RETURN'] = [$this->itinerary('BOM', 'DEL', $back, '202')];
        }
        Http::fake(['*/air-search-all' => Http::response(['searchResult' => ['tripInfos' => $tripInfos], 'status' => ['success' => true]])]);

        return $this->get(route('flights.search', array_filter([
            'from' => 'DEL', 'to' => 'BOM', 'depart_date' => $out, 'return_date' => $tripType === 'return' ? $back : null,
            'adults' => 1, 'trip_type' => $tripType, 'cabin_class' => 'ECONOMY', 'fare_type' => 'REGULAR',
        ])));
    }

    public function test_one_way_results_offer_compare(): void
    {
        $this->search('oneway')->assertOk()->assertSee('frx-compare-btn', false)->assertSee('id="frxDates"', false);
    }

    public function test_round_trip_results_have_no_compare(): void
    {
        $this->search('return')->assertOk()->assertSee('frx-rt-grid', false)->assertDontSee('frx-compare-btn', false)->assertDontSee('id="frxDates"', false);
    }
}
