<?php

namespace Tests\Unit;

use App\Support\RoomLabel;
use PHPUnit\Framework\TestCase;

/** Hotel page room titles, as TripJack's portal shows them. */
class RoomLabelTest extends TestCase
{
    public function test_same_room_in_every_room_shows_the_count(): void
    {
        $room = ['name' => 'Standard Double Room'];

        $this->assertSame('Standard Double Room', RoomLabel::titleForOption(['roomInfo' => [$room]]));
        $this->assertSame('2 x Standard Double Room', RoomLabel::titleForOption(['roomInfo' => [$room, $room]]));
        $this->assertSame('3 x Standard Double Room', RoomLabel::titleForOption(['roomInfo' => [$room, $room, $room]]));
        $this->assertSame('Room 1: Deluxe | Room 2: Standard', RoomLabel::titleForOption(['roomInfo' => [['name' => 'Deluxe'], ['name' => 'Standard']]]));
        $this->assertSame('Standard Room', RoomLabel::titleForOption([], 'Standard Room'));
    }
}
