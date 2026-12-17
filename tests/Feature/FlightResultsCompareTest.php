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

    public function test_flight_details_list_each_flight_with_the_layover_and_seats_once(): void
    {
        $date = now()->addDays(30)->toDateString();
        $fare = fn (string $id, float $tf, string $type) => ['id' => $id, 'fareIdentifier' => $type, 'fd' => ['ADULT' => ['fC' => ['TF' => $tf, 'BF' => $tf - 800], 'rT' => 1, 'cc' => 'ECONOMY', 'cB' => 'R', 'sR' => 9, 'bI' => ['iB' => '15 Kg', 'cB' => '7 Kg']]]];
        $seg = fn ($id, $no, $from, $fromCity, $to, $toCity, $dt, $at, $cT = 0) => ['id' => $id, 'fD' => ['aI' => ['code' => '6E', 'name' => 'IndiGo'], 'fN' => $no, 'eT' => '320'],
            'da' => ['code' => $from, 'city' => $fromCity, 'name' => $fromCity.' Airport', 'terminal' => 'T1'], 'aa' => ['code' => $to, 'city' => $toCity, 'name' => $toCity.' Airport'],
            'dt' => $date.'T'.$dt, 'at' => $date.'T'.$at, 'duration' => 120, 'cT' => $cT, 'stops' => 0, 'sN' => $id === 'a' ? 0 : 1];
        Http::fake(['*/air-search-all' => Http::response(['status' => ['success' => true], 'searchResult' => ['tripInfos' => ['ONWARD' => [[
            'sI' => [$seg('a', '6245', 'DEL', 'Delhi', 'BOM', 'Mumbai', '06:10', '08:10', 130), $seg('b', '511', 'BOM', 'Mumbai', 'STV', 'Surat', '10:20', '11:20')],
            'totalPriceList' => [$fare('P1', 7591, 'PUBLISHED'), $fare('P2', 8011, 'CORPORATE')],
        ]]]]])]);

        $html = $this->get(route('flights.search', ['from' => 'DEL', 'to' => 'STV', 'depart_date' => $date, 'adults' => 1, 'trip_type' => 'oneway', 'cabin_class' => 'ECONOMY']))
            ->assertOk()->getContent();
        if ($out = getenv('SHOT_OUT')) {
            file_put_contents($out, $html);
        }
        preg_match('#<script[^>]*id="frxFlightData"[^>]*>(.*?)</script>#s', $html, $m);
        $data = collect(json_decode($m[1], true))->first();

        $this->assertSame('Delhi → Surat', $data['legs'][0]['title']);
        $this->assertCount(2, $data['legs'][0]['segs']);
        $this->assertSame('6E 6245', $data['legs'][0]['segs'][0]['flightNo']);
        $this->assertSame('Change of planes at Mumbai · 2h 10m layover', $data['legs'][0]['segs'][0]['layover']);
        $this->assertSame('9 seats left', $data['seats']);
        $this->assertSame('Economy, Refundable', $data['fare']);
        // Seats are the flight's, not each fare's: no "(9 left)" in the fare table.
        $this->assertSame(['Published', 'Corporate'], array_map(fn ($f) => $f[0], $data['fares']));
    }

    public function test_round_trip_results_have_no_compare(): void
    {
        $this->search('return')->assertOk()->assertSee('frx-rt-grid', false)->assertDontSee('frx-compare-btn', false)->assertDontSee('id="frxDates"', false);
    }
}
