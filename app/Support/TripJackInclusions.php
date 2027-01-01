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
        foreach (self::pieces($items) as $item) {
            if (stripos($item, 'tariffNotes') !== false) {
                $long[] = $item;

                continue;
            }
            // One piece can hold several short lines ("… stay.<br/>Happy
            // Hour …"): each is an inclusion. A piece with a long line is
            // note text and stays whole.
            $lines = self::lines($item);
            if (collect($lines)->contains(fn ($line) => mb_strlen($line) > 80)) {
                $long[] = $item;
            } else {
                array_push($inclusions, ...$lines);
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

    /**
     * TripJack's pieces put back together and cut where TripJack meant:
     * its cut at every ";" also splits HTML codes, so "stay.&lt;br/&gt;Happy
     * Hour" arrived as "stay. &lt" + "br/&gt" + "Happy Hour" (Westin Goa).
     * Only those cuts are glued back; other pieces stay as TripJack sent them.
     *
     * @return list<string>
     */
    private static function pieces(array $items): array
    {
        $strings = array_values(array_filter($items, fn ($i) => is_string($i) && trim($i) !== ''));
        if ($strings === []) {
            return [];
        }
        // Glue back only a cut HTML code ("&lt" + "br/&gt" → "&lt;br/&gt"):
        // a piece ending in "&word"/"&#123" lost its ";" to TripJack's cut.
        $pieces = [];
        foreach ($strings as $piece) {
            $last = count($pieces) - 1;
            if ($last >= 0 && preg_match('/&#?[a-z0-9]{2,8}$/i', $pieces[$last])) {
                $pieces[$last] .= ';'.$piece;
            } else {
                $pieces[] = $piece;
            }
        }

        return $pieces;
    }

    /**
     * A piece as readable lines: codes decoded (twice: TripJack sometimes
     * encodes them twice), cut at line breaks, tags removed, empty or
     * punctuation-only leftovers dropped.
     *
     * @return list<string>
     */
    private static function lines(string $piece): array
    {
        $text = html_entity_decode(html_entity_decode($piece, ENT_QUOTES | ENT_HTML5), ENT_QUOTES | ENT_HTML5);

        return collect(preg_split('/<br\s*\/?>|<\/(?:p|li|div)>|\n/i', $text))
            ->map(fn ($p) => trim(preg_replace('/\s+/', ' ', strip_tags($p))))
            ->reject(fn ($p) => $p === '' || preg_match('/^[\s.,;:|\/&<>-]*$/', $p))
            ->values()->all();
    }
}
