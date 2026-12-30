<?php

namespace Tests\Unit;

use App\Support\TripJackNotes;
use PHPUnit\Framework\TestCase;

class TripJackNotesTest extends TestCase
{
    private const RAW = '{"pets":"No pets allowed, no service animals permitted. ","check_out":"Check out before noon. ","know_before_you_go":"Reservations are guaranteed only after payment.The property has 2 floors. ","smoking":"Smoking is not allowed. ","check_in":"Check in after 2:00 PM. ","min_booking_age":"Minimum age to rent: 18. "};{"Special Instructions":"Front desk staff will greet guests on arrival. "};{"Instructions":"Extra-person charges may apply and vary depending on property policyGovernment-issued photo identification may be required at check-in for chargesSpecial requests are subject to availability and are not guaranteedThe name on the booking must match. Free WiFi in the lobby."};{"Optional":"Fee for buffet breakfast: approximately INR 500 for adults"}';

    public function test_raw_json_notes_become_labelled_sections(): void
    {
        $sections = TripJackNotes::sections(self::RAW);
        $labels = array_column($sections, 'label');

        $this->assertSame(['Check-in', 'Check-out', 'Minimum age'], array_slice($labels, 0, 3));
        $this->assertContains('Know before you go', $labels);
        $this->assertContains('Special instructions', $labels);
        $this->assertContains('Optional fees', $labels);

        $all = implode(' | ', array_merge(...array_column($sections, 'items')));
        $this->assertStringNotContainsString('{', $all);
        $this->assertStringNotContainsString('"', $all);
        $this->assertStringContainsString('Check in after 2:00 PM.', $all);
        $this->assertStringContainsString('property policy. | Government-issued', $all);
        $this->assertStringContainsString('not guaranteed. | The name', $all);
        $this->assertStringContainsString('payment. | The property', $all);
        $this->assertStringContainsString('Free WiFi', $all);
    }

    public function test_json_with_line_breaks_inside_a_tariff_note_is_still_read(): void
    {
        $raw = "tariffNotes: {\"know_before_you_go\":\"Up to 2 children stay free.\nCashless payment methods are available. \"};{\"Special Instructions\":\"Front desk staff will greet guests.\n\",\"Instructions\":\"Special requests may incur additional charges;special requests cannot be guaranteed.\nMobile payment options include: Google Pay, Paytm, and PhonePeThis property reserves the right to pre-authorize the card.\"}";

        $sections = TripJackNotes::sections(null, [$raw]);
        $labels = array_column($sections, 'label');
        $all = implode(' | ', array_merge(...array_column($sections, 'items')));

        $this->assertSame(['Know before you go', 'Special instructions', 'Instructions'], $labels);
        $this->assertStringNotContainsString('{', $all);
        $this->assertStringNotContainsString('"', $all);
        $this->assertStringContainsString('charges; special requests', $all);
        $this->assertStringContainsString('and PhonePe. | This property', $all);
    }

    public function test_plain_text_notes_and_tariff_lines_still_show(): void
    {
        $sections = TripJackNotes::sections('Please carry a valid ID.', ['Optional fees: Parking INR 200 per day', 'Please carry a valid ID.']);

        $this->assertCount(2, $sections);
        $this->assertNull($sections[0]['label']);
        $this->assertSame('Optional fees', $sections[1]['label']);
        $this->assertSame(['Parking INR 200 per day'], $sections[1]['items']);
    }

    public function test_rules_already_shown_in_important_information_are_dropped(): void
    {
        $sections = TripJackNotes::sections('{"know_before_you_go":"Cashless payment methods are available. Pool closes at 8 PM. "};{"Instructions":"Front desk staff will greet guests on arrival."}');
        $hotelInfo = '<ul><li>Cashless payment methods are available</li><li>Front desk staff will greet guests on arrival.</li></ul>';

        $left = TripJackNotes::without($sections, $hotelInfo, null);

        $this->assertSame([['label' => 'Know before you go', 'items' => ['Pool closes at 8 PM.']]], $left);
        $this->assertSame([], TripJackNotes::without($sections, $hotelInfo.'<p>Pool closes at 8 PM.</p>'));
    }

    public function test_empty_notes_give_nothing(): void
    {
        $this->assertSame([], TripJackNotes::sections(null));
        $this->assertSame([], TripJackNotes::sections('  ', []));
    }
}
