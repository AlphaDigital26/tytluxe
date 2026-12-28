<?php

namespace Tests\Feature;

use App\Services\TripJack\TripJackClient;
use App\Services\TripJack\TripJackListingSearch;
use Tests\TestCase;

/**
 * TripJack's live Listing priced an overseas hotel in its local currency
 * (AED 962 for Taj Exotica Dubai, whose Detail was INR 23,813): only INR
 * prices may reach the hotel cards.
 */
class HotelListingCurrencyTest extends TestCase
{
    protected function listing(array $options): \Illuminate\Support\Collection
    {
        $client = \Mockery::mock(TripJackClient::class);
        $client->shouldReceive('listing')->andReturn(['hotels' => [['hotelId' => '100000003248', 'options' => $options]]]);

        return (new TripJackListingSearch($client))->searchByHids([100000003248], '2027-01-10', '2027-01-11', [['adults' => 2]])['options'];
    }

    public function test_a_price_in_another_currency_is_never_shown(): void
    {
        $options = $this->listing([
            ['optionId' => 'aed', 'pricing' => ['totalPrice' => 870, 'currency' => 'AED']],
            ['optionId' => 'inr', 'pricing' => ['totalPrice' => 21300, 'currency' => 'INR']],
        ]);
        $this->assertSame('inr', $options['100000003248']['optionId']);
        $this->assertGreaterThan(21300, $options['100000003248']['customerPrice']);
    }

    public function test_a_hotel_priced_only_in_another_currency_is_left_unpriced(): void
    {
        $this->assertFalse($this->listing([['optionId' => 'aed', 'pricing' => ['totalPrice' => 870, 'currency' => 'AED']]])->has('100000003248'));
    }
}
