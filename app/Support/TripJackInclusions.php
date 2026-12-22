<?php

namespace App\Support;

class TripJackInclusions
{
    /**
     * TripJack sometimes puts the hotel's whole "tariffNotes" (check-in
     * rules, fees, know-before-you-go) inside `inclusions`, cut into pieces
     * at every ";" — even the one in "doesn&#039;t". Shown as pills that was
     * a wall of green bubbles. Short items stay inclusions; the long text is
     * put back together and returned as readable note lines.
     *
     * @return array{0: list<string>, 1: list<string>}
     */
    public static function split(array $items): array
    {
        $inclusions = [];
        $long = [];
        foreach ($items as $item) {
            if (! is_string($item) || trim($item) === '') {
                continue;
            }
            if (mb_strlen($item) > 80 || stripos($item, 'tariffNotes') !== false) {
                $long[] = $item;
            } else {
                $inclusions[] = trim(html_entity_decode($item, ENT_QUOTES | ENT_HTML5));
            }
        }

        $notes = [];
        if ($long !== []) {
            $text = html_entity_decode(implode(';', $long), ENT_QUOTES | ENT_HTML5);
            $text = trim(preg_replace('/^\s*tariffNotes\s*:\s*/i', '', $text));
            // ",Optional fees: …" / ",Know before you go: …" start new sections.
            $notes = collect(preg_split('/,(?=\s*[A-Z][A-Za-z ]{2,40}:)/', $text))
                ->map(fn ($line) => trim(preg_replace('/\s+/', ' ', $line)))
                ->filter()->values()->all();
        }

        return [array_values(array_unique($inclusions)), $notes];
    }
}
