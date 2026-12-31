<?php

namespace App\Support;

class TripJackNotes
{
    /** Headings for TripJack's note keys; anything else gets a tidied key. */
    private const LABELS = [
        'check_in' => 'Check-in',
        'checkin' => 'Check-in',
        'check_out' => 'Check-out',
        'checkout' => 'Check-out',
        'min_booking_age' => 'Minimum age',
        'know_before_you_go' => 'Know before you go',
        'house_rules' => 'House rules',
        'special_instructions' => 'Special instructions',
        'optional' => 'Optional fees',
        'mandatory' => 'Fees paid at the hotel',
        'mandatory_fees' => 'Fees paid at the hotel',
    ];

    /** Real names with a capital inside, kept whole by tidy(). */
    private const CAMEL_WORDS = [
        'PhonePe', 'WiFi', 'PayPal', 'MasterCard', 'YouTube', 'iPhone', 'iPad',
        'McDonald', 'McDonalds', 'TripAdvisor', 'WhatsApp', 'AirPods', 'PlayStation', 'GPay',
        'BigBasket', 'MakeMyTrip', 'JetBlue', 'IndiGo', 'SpiceJet', 'AirAsia', 'FedEx', 'DoorDash',
    ];

    /** Shown first, in this order; the rest keep TripJack's order. */
    private const FIRST = ['Check-in', 'Check-out', 'Minimum age'];

    /**
     * TripJack's rate notes come as raw JSON objects glued with ";"
     * ({"pets":"…","check_in":"…"};{"Instructions":"…"}), often with
     * sentences run together ("…policyGovernment-issued…"). Turns them,
     * plus the tariff note lines, into labelled sections of sentences.
     *
     * @return list<array{label: ?string, items: list<string>}>
     */
    public static function sections(mixed $bookingNotes, array $tariffNotes = []): array
    {
        $sections = [];
        $texts = collect(is_array($bookingNotes) ? $bookingNotes : [$bookingNotes])
            ->flatten()->filter(fn ($n) => is_string($n) && trim($n) !== '');

        foreach ($texts as $text) {
            foreach (self::parse($text) as $section) {
                $sections[] = $section;
            }
        }
        // Tariff note lines can carry the same JSON, so they go through parse() too.
        foreach ($tariffNotes as $line) {
            if (is_string($line) && trim($line) !== '') {
                array_push($sections, ...self::parse($line));
            }
        }

        // Same rule sent twice (both note fields) — show it once.
        $seen = [];
        $sections = array_values(array_filter(array_map(function ($s) use (&$seen) {
            $s['items'] = array_values(array_filter($s['items'], function ($i) use (&$seen) {
                $key = self::key($i);
                if ($key === '' || isset($seen[$key])) {
                    return false;
                }

                return $seen[$key] = true;
            }));

            return $s;
        }, $sections), fn ($s) => $s['items'] !== []));

        usort($sections, function ($a, $b) {
            $ra = array_search($a['label'], self::FIRST, true);
            $rb = array_search($b['label'], self::FIRST, true);

            return ($ra === false ? 99 : $ra) <=> ($rb === false ? 99 : $rb);
        });

        return $sections;
    }

    /**
     * Drops the rules the page already shows elsewhere (the hotel's own
     * "Important Information"), so the same sentences aren't listed twice.
     *
     * @param  list<array{label: ?string, items: list<string>}>  $sections
     * @return list<array{label: ?string, items: list<string>}>
     */
    public static function without(array $sections, ?string ...$shownElsewhere): array
    {
        $shown = [];
        foreach ($shownElsewhere as $html) {
            // Each list item / paragraph on its own, so items without a full stop don't merge.
            $parts = preg_split('/<\/(?:li|p|div)>|<br\s*\/?>/i', html_entity_decode((string) $html, ENT_QUOTES | ENT_HTML5));
            foreach ($parts as $part) {
                foreach (self::sentences($part) as $s) {
                    $shown[self::key($s)] = true;
                }
            }
        }
        if ($shown === []) {
            return $sections;
        }

        return array_values(array_filter(array_map(function ($s) use ($shown) {
            $s['items'] = array_values(array_filter($s['items'], fn ($i) => ! isset($shown[self::key($i)])));

            return $s;
        }, $sections), fn ($s) => $s['items'] !== []));
    }

    private static function key(string $sentence): string
    {
        return mb_strtolower(preg_replace('/\W+/u', '', $sentence));
    }

    /** @return list<array{label: ?string, items: list<string>}> */
    private static function parse(string $text): array
    {
        // Line breaks inside the JSON strings make json_decode fail, so flatten them.
        $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode($text, ENT_QUOTES | ENT_HTML5)));
        $text = trim(preg_replace('/^tariffNotes\s*:\s*/i', '', $text));
        $start = strpos($text, '{"');
        $end = strrpos($text, '}');
        if ($start === false || $end === false || $end < $start) {
            return [self::plainLine($text)];
        }

        $sections = [];
        $before = trim(substr($text, 0, $start), " ;,");
        if ($before !== '') {
            $sections[] = self::plainLine($before);
        }

        $json = substr($text, $start, $end - $start + 1);
        foreach (preg_split('/}\s*[;,]?\s*{/', $json) as $chunk) {
            $chunk = '{'.trim($chunk, '{} ').'}';
            $data = json_decode($chunk, true);
            if (! is_array($data)) {
                // Broken JSON (e.g. a stray quote): pull out the "key":"value" pairs.
                preg_match_all('/"([^"]{1,40})"\s*:\s*"(.*?)"\s*(?=,\s*"[^"]{1,40}"\s*:|}$)/s', $chunk, $m, PREG_SET_ORDER);
                $data = [];
                foreach ($m as $pair) {
                    $data[$pair[1]] = stripcslashes($pair[2]);
                }
                if ($data === []) {
                    $sections[] = self::plainLine(trim(str_replace(['{', '}', '"'], ' ', $chunk)));

                    continue;
                }
            }
            foreach ($data as $key => $value) {
                $value = is_array($value) ? implode(' ', array_filter(\Illuminate\Support\Arr::flatten($value), 'is_string')) : (string) $value;
                $items = self::sentences($value);
                if ($items !== []) {
                    $sections[] = ['label' => self::label((string) $key), 'items' => $items];
                }
            }
        }

        $after = trim(substr($text, $end + 1), " ;,");
        if ($after !== '') {
            $sections[] = self::plainLine($after);
        }

        return $sections;
    }

    /** "Optional fees: …" lines keep their heading. */
    private static function plainLine(string $line): array
    {
        $line = trim(html_entity_decode($line, ENT_QUOTES | ENT_HTML5));
        if (preg_match('/^([A-Z][A-Za-z ]{2,40}):\s*(.+)$/s', $line, $m)) {
            return ['label' => self::label($m[1]), 'items' => self::sentences($m[2])];
        }

        return ['label' => null, 'items' => self::sentences($line)];
    }

    private static function label(string $key): string
    {
        $norm = strtolower(trim(preg_replace('/[\s_]+/', '_', trim($key)), '_'));

        return self::LABELS[$norm] ?? ucfirst(str_replace('_', ' ', $norm));
    }

    /** @return list<string> */
    private static function sentences(string $text): array
    {
        $text = strip_tags(str_ireplace(['<br>', '<br/>', '<br />', '</p>', '</li>'], ' ', $text));
        $text = self::tidy($text);
        if ($text === '') {
            return [];
        }

        return collect(preg_split('/(?<=[.!?])\s+(?=[A-Z0-9])|\s+-\s+(?=[A-Z])/', $text))
            ->map(fn ($s) => trim($s, " \t\n\r-•"))
            ->filter(fn ($s) => $s !== '')
            ->values()->all();
    }

    /** Puts back the breaks TripJack drops between sentences. */
    public static function tidy(string $text): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text));
        // "...are:Al Maktoum" — but leave times like 2:00 alone.
        $text = preg_replace('/:(?=[A-Za-z])/', ': ', $text);
        // "charges;special requests" — missing space after a semicolon.
        $text = preg_replace('/;(?=\S)/', '; ', $text);
        // "...after payment.The property" — missing space after a full stop.
        $text = preg_replace('/([a-z]{2})([.!?])([A-Z][a-z])/', '$1$2 $3', $text);

        // Names written in CamelCase must not be split ("PhonePe", "WiFi").
        $keep = [];
        $text = preg_replace_callback('/\b(?:'.implode('|', self::CAMEL_WORDS).')(?=[A-Z]|\b)/', function ($m) use (&$keep) {
            $keep[] = $m[0];

            return "\x01".(count($keep) - 1)."\x02";
        }, $text);

        // "...policyGovernment-issued" / "...PhonePeThis property" → two sentences.
        $text = preg_replace('/([a-z\x02]|[0-9])([A-Z][a-z])/', '$1. $2', $text);
        // "...per stayA tax is..."
        $text = preg_replace('/([a-z]{2}|[0-9])([A-Z]) (?=[a-z])/', '$1. $2 ', $text);

        $text = preg_replace_callback('/\x01(\d+)\x02/', fn ($m) => $keep[(int) $m[1]], $text);

        return trim($text);
    }
}
