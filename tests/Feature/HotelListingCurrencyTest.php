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

    protected function cityBatch(array $soloResponse): \Illuminate\Support\Collection
    {
        $client = \Mockery::mock(TripJackClient::class);
        $client->shouldReceive('listingBatches')->andReturn([['hotels' => [
            ['hotelId' => '100000003248', 'options' => [['optionId' => 'bad', 'pricing' => ['totalPrice' => 850.16, 'currency' => 'INR']]]],
            ['hotelId' => '100000000520', 'options' => [['optionId' => 'ok', 'pricing' => ['totalPrice' => 11910.66, 'currency' => 'INR']]]],
        ]]]);
        $client->shouldReceive('listing')->once()->withArgs(fn ($in, $out, $rooms, $hids) => $hids === [100000003248])->andReturn($soloResponse);

        return (new TripJackListingSearch($client))->searchCity([100000003248, 100000000520], '2027-01-10', '2027-01-11', [['adults' => 2]])['options'];
    }

    public function test_a_too_low_batch_price_is_replaced_by_the_hotels_own_price(): void
    {
        $options = $this->cityBatch(['hotels' => [['hotelId' => '100000003248', 'options' => [['optionId' => 'real', 'pricing' => ['totalPrice' => 20854.35, 'currency' => 'INR']]]]]]);
        $this->assertSame('real', $options['100000003248']['optionId']);
        $this->assertSame('ok', $options['100000000520']['optionId']);
    }

    public function test_a_too_low_price_that_cannot_be_rechecked_is_not_shown(): void
    {
        $this->assertFalse($this->cityBatch(['hotels' => []])->has('100000003248'));
    }
}
