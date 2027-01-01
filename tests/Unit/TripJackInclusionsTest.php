<?php

namespace Tests\Unit;

use App\Support\TripJackInclusions;
use PHPUnit\Framework\TestCase;

/** TripJack's tariff notes arriving inside `inclusions`, cut at every ";". */
class TripJackInclusionsTest extends TestCase
{
    public function test_long_tariff_notes_become_note_lines_and_short_items_stay(): void
    {
        [$inclusions, $notes] = TripJackInclusions::split([
            'Free WiFi',
            'tariffNotes: CheckIn instructions: - Extra-person charges may apply and vary depending on property policy - Photo ID may be required',
            'special requests cannot be guaranteed,CheckIn special instructions: This property doesn&#039',
            't offer after-hours check-in. Front desk staff will greet guests on arrival at the property.,Optional fees: - Fee for buffet breakfast: approximately THB 460',
            'Breakfast &amp; dinner',
        ]);

        $this->assertSame(['Free WiFi', 'Breakfast & dinner'], $inclusions);
        $this->assertCount(3, $notes);
        $this->assertStringStartsWith('CheckIn instructions: - Extra-person charges', $notes[0]);
        // The ";" TripJack cut at is put back: "doesn't" reads normally again.
        $this->assertStringContainsString("This property doesn't offer after-hours check-in.", $notes[1]);
        $this->assertStringStartsWith('Optional fees:', $notes[2]);
        $this->assertSame([[], []], TripJackInclusions::split([]));
    }

    public function test_html_codes_cut_by_tripjack_are_put_back_and_read_as_lines(): void
    {
        // As TripJack sent it for The Westin Goa: "<br/>" arrived encoded and
        // cut at its ";", showing "br/&gt" and "&lt" pills.
        [$inclusions, $notes] = TripJackInclusions::split([
            '&lt',
            'br/&gt',
            'Enjoy an extra INR 750 credit at Drift Pool Bar once during your stay. &lt',
            'br/&gt',
            'Happy Hour / Elite Hour: Daily from 4:00 PM to 6:00 PM &lt',
            'br/&gt',
            'Breakfast',
        ]);

        $this->assertSame([
            'Enjoy an extra INR 750 credit at Drift Pool Bar once during your stay.',
            'Happy Hour / Elite Hour: Daily from 4:00 PM to 6:00 PM',
            'Breakfast',
        ], $inclusions);
        $this->assertSame([], $notes);
    }
}
