<?php

namespace App\Support;

use App\Filament\Pages\FlightSettings as FlightSettingsPage;
use App\Filament\Pages\HotelListingSettings;
use App\Filament\Pages\TripJackNotifications;
use App\Filament\Resources\Bookings\BookingResource;
use App\Filament\Resources\Enquiries\EnquiryResource;
use App\Filament\Resources\FlightBookings\FlightBookingResource;
use App\Filament\Resources\PackageBookings\PackageBookingResource;
use App\Filament\Resources\Reviews\ReviewResource;
use App\Models\Booking;
use App\Models\Enquiry;
use App\Models\Review;
use App\Models\Setting;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * The numbers behind the admin dashboard, in one place so every card counts
 * the same way. Database only — never calls TripJack, so the dashboard
 * always opens quickly.
 */
class DashboardData
{
    /** Booking statuses that count as a sale (money kept, trip going ahead). */
    public const SOLD = ['confirmed', 'pending_confirmation'];

    public static function sales(): Builder
    {
        return Booking::whereIn('status', self::SOLD);
    }

    /**
     * Things a person should act on, most urgent first. Only items with
     * something to do, and only ones this admin is allowed to open.
     *
     * @return array<int, array{icon: string, tone: string, count: ?int, title: string, text: string, url: string, button: string}>
     */
    public static function todo(): array
    {
        $items = [];

        // Only for the people who call guests back (Content and Analyst can
        // read enquiries but don't handle them).
        if (auth('admin')->user()?->can('create', Enquiry::class) && ($n = Enquiry::where('status', 'new')->count())) {
            $items[] = ['icon' => '📞', 'tone' => 'danger', 'count' => $n,
                'title' => $n === 1 ? 'New enquiry waiting for a call' : 'New enquiries waiting for a call',
                'text' => 'Guests asked about a trip and nobody has contacted them yet.',
                'url' => EnquiryResource::getUrl('index').'?tab=new', 'button' => 'Call them'];
        }

        if (BookingResource::canViewAny() && ($n = HotelBookingStatus::applyNeedsAttention(BookingResource::getEloquentQuery())->count())) {
            $items[] = ['icon' => '🏨', 'tone' => 'danger', 'count' => $n,
                'title' => $n === 1 ? 'Hotel booking needs a look' : 'Hotel bookings need a look',
                'text' => 'Something is stuck or a refund could not be paid automatically.',
                'url' => BookingResource::getUrl('index').'?tab=attention', 'button' => 'See bookings'];
        }

        if (FlightBookingResource::canViewAny() && ($n = FlightBookingStatus::applyNeedsAttention(FlightBookingResource::getEloquentQuery())->count())) {
            $items[] = ['icon' => '✈️', 'tone' => 'danger', 'count' => $n,
                'title' => $n === 1 ? 'Flight booking needs a look' : 'Flight bookings need a look',
                'text' => 'A ticket, cancellation or refund did not finish by itself.',
                'url' => FlightBookingResource::getUrl('index').'?tab=attention', 'button' => 'See bookings'];
        }

        if (PackageBookingResource::canViewAny() && ($n = PackageBookingStatus::applyNeedsAttention(PackageBookingResource::getEloquentQuery())->count())) {
            $items[] = ['icon' => '🧳', 'tone' => 'danger', 'count' => $n,
                'title' => $n === 1 ? 'Package booking needs a look' : 'Package bookings need a look',
                'text' => 'A guest asked to cancel, a balance is due today or tomorrow, or a refund needs action.',
                'url' => PackageBookingResource::getUrl('index').'?tab=attention', 'button' => 'See bookings'];
        }

        if (\App\Filament\Resources\CabBookings\CabBookingResource::canViewAny() && ($n = CabBookingStatus::applyNeedsAttention(\App\Filament\Resources\CabBookings\CabBookingResource::getEloquentQuery())->count())) {
            $items[] = ['icon' => '🚕', 'tone' => 'danger', 'count' => $n,
                'title' => $n === 1 ? 'Cab booking needs a look' : 'Cab bookings need a look',
                'text' => 'A cab could not be confirmed, a cancellation is pending, or a refund needs action.',
                'url' => \App\Filament\Resources\CabBookings\CabBookingResource::getUrl('index').'?tab=attention', 'button' => 'See bookings'];
        }

        $balance = self::walletBalance();
        $lastCheck = $balance && $balance['checked_at'] ? Carbon::parse($balance['checked_at']) : null;
        if (FlightSettingsPage::canAccess() && (! $lastCheck || $lastCheck->lt(now()->subMinutes(self::WALLET_STALE_MINUTES)))) {
            // The same scheduler sends guests' emails and finishes bookings
            // in the background, so this matters beyond the wallet.
            $items[] = ['icon' => '⚙️', 'tone' => 'warning', 'count' => null,
                'title' => 'Automatic background tasks may not be running',
                'text' => ($lastCheck ? 'The TripJack wallet was last checked '.$lastCheck->diffForHumans().'.' : 'The TripJack wallet has never been checked automatically.')
                    .' These tasks also send guests\' emails and finish bookings. Ask your developer to check the server\'s scheduled tasks (cron).',
                'url' => FlightSettingsPage::getUrl(), 'button' => 'Check wallet now'];
        }
        if ($balance !== null && $balance['low']) {
            $items[] = ['icon' => '💳', 'tone' => 'danger', 'count' => null,
                'title' => 'TripJack wallet is running low',
                'text' => 'Only ₹'.number_format($balance['amount'], 0).' left. Top it up, or new hotel, flight and cab bookings will fail.',
                'url' => FlightSettingsPage::canAccess() ? FlightSettingsPage::getUrl() : '#', 'button' => 'Details'];
        }

        if (ReviewResource::canViewAny() && ($n = Review::where('is_published', false)->count())) {
            $items[] = ['icon' => '⭐', 'tone' => 'warning', 'count' => $n,
                'title' => $n === 1 ? 'Guest review waiting for approval' : 'Guest reviews waiting for approval',
                'text' => 'Read them and switch on the ones you want shown on the website.',
                'url' => ReviewResource::getUrl('index').'?tableFilters[is_published][value]=0', 'button' => 'Review them'];
        }

        if (! HotelSettings::bookingEnabled() && HotelListingSettings::canAccess()) {
            $items[] = ['icon' => '⏸️', 'tone' => 'warning', 'count' => null,
                'title' => 'Online hotel booking is switched OFF',
                'text' => 'Guests can browse hotels but cannot book. Switch it back on when you are ready.',
                'url' => HotelListingSettings::getUrl(), 'button' => 'Hotel settings'];
        }

        if (! FlightSettings::bookingEnabled() && FlightSettingsPage::canAccess()) {
            $items[] = ['icon' => '⏸️', 'tone' => 'warning', 'count' => null,
                'title' => 'Online flight booking is switched OFF',
                'text' => 'Guests cannot search or book flights right now.',
                'url' => FlightSettingsPage::getUrl(), 'button' => 'Flight settings'];
        }

        $cabSettings = \App\Filament\Pages\CabSettings::canAccess();
        if ($cabSettings && ! \App\Services\CabBookingService::configured()) {
            $items[] = ['icon' => '🛠️', 'tone' => 'warning', 'count' => null,
                'title' => 'Cab booking is not set up yet',
                'text' => 'Guests can search cabs but not book them until your developer adds your TripJack user ID (TRIPJACK_CAB_AGENT_ID).',
                'url' => \App\Filament\Pages\CabSettings::getUrl(), 'button' => 'Cab settings'];
        } elseif ($cabSettings && ! CabSettings::bookingEnabled()) {
            $items[] = ['icon' => '⏸️', 'tone' => 'warning', 'count' => null,
                'title' => 'Online cab booking is switched OFF',
                'text' => 'Guests cannot search or book cabs right now.',
                'url' => \App\Filament\Pages\CabSettings::getUrl(), 'button' => 'Cab settings'];
        }

        if ($n = (int) auth('admin')->user()?->unreadNotifications()->count()) {
            $items[] = ['icon' => '🔔', 'tone' => 'info', 'count' => $n,
                'title' => $n === 1 ? 'Unread alert' : 'Unread alerts',
                'text' => 'Automatic warnings from the website, such as TripJack problems.',
                'url' => TripJackNotifications::getUrl(), 'button' => 'Read'];
        }

        return $items;
    }

    /** @return array{amount: float, low: bool, checked_at: ?string}|null */
    public static function walletBalance(): ?array
    {
        $last = Setting::getJson('tripjack_alert.last_balance', []);
        if (! isset($last['amount'])) {
            return null;
        }

        return [
            'amount' => (float) $last['amount'],
            'low' => (float) $last['amount'] < FlightSettings::lowBalanceAlert(),
            'checked_at' => $last['checked_at'] ?? null,
        ];
    }

    /** No reading for this long means the automatic 15-minute check has stopped. */
    public const WALLET_STALE_MINUTES = 60;

    /**
     * The wallet in plain words for the dashboard cards. The balance is read
     * by tripjack:health-check, which only runs when the server's scheduler
     * (cron) is set up — so "never checked" or "last checked hours ago" means
     * that is not running, not that the wallet is empty.
     *
     * @return array{value: string, hint: string, problem: bool, url: ?string}
     */
    public static function walletStatus(): array
    {
        $wallet = self::walletBalance();
        $at = $wallet && $wallet['checked_at'] ? Carbon::parse($wallet['checked_at']) : null;
        $stale = ! $at || $at->lt(now()->subMinutes(self::WALLET_STALE_MINUTES));
        $url = FlightSettingsPage::canAccess() ? FlightSettingsPage::getUrl() : null;

        return [
            'value' => $wallet ? '₹'.number_format($wallet['amount'], 0) : 'Not checked',
            'hint' => match (true) {
                $wallet === null => 'Automatic checks are not running. Open Flight Settings and click "Check wallet now"; ask your developer to set up the server\'s scheduled tasks (cron).',
                $stale => 'Last checked '.$at->diffForHumans().' — automatic checks seem to have stopped. Click to check now.',
                $wallet['low'] => 'Low — please top up',
                default => 'Enough for new bookings · checked '.$at->diffForHumans(),
            },
            'problem' => $wallet === null || $stale || $wallet['low'],
            'url' => $url,
        ];
    }

    /**
     * Check-ins, flight and package departures in the next $days days, soonest first.
     *
     * @return array<int, array{date: Carbon, icon: string, guest: string, what: string, url: string, status: array}>
     */
    public static function upcomingTrips(int $days = 7, int $limit = 8): array
    {
        $trips = [];

        if (BookingResource::canViewAny()) {
            BookingResource::getEloquentQuery()->with('hotel')
                ->whereIn('status', self::SOLD)->whereNull('cancellation_requested_at')
                ->whereBetween('check_in', [today(), today()->addDays($days)])
                ->orderBy('check_in')->limit($limit)->get()
                ->each(function (Booking $b) use (&$trips) {
                    $trips[] = ['date' => Carbon::parse($b->check_in), 'icon' => '🏨', 'guest' => (string) $b->lead_guest_name,
                        'what' => ($b->hotel?->title ?? 'Hotel').($b->check_out ? ' · '.Carbon::parse($b->check_in)->diffInDays(Carbon::parse($b->check_out)).' nights' : ''),
                        'url' => BookingResource::getUrl('view', ['record' => $b]), 'status' => HotelBookingStatus::for($b)];
                });
        }

        if (FlightBookingResource::canViewAny()) {
            FlightBookingResource::getEloquentQuery()
                ->where('status', 'confirmed')->whereNull('cancellation_requested_at')
                ->whereBetween('flight_departure_date', [today(), today()->addDays($days)])
                ->orderBy('flight_departure_date')->limit($limit)->get()
                ->each(function (Booking $b) use (&$trips) {
                    $trips[] = ['date' => Carbon::parse($b->flight_departure_date), 'icon' => '✈️', 'guest' => (string) $b->lead_guest_name,
                        'what' => str_replace('-', ' → ', (string) $b->flight_route).($b->flight_journey_type === 'RETURN' ? ' (round trip)' : ''),
                        'url' => FlightBookingResource::getUrl('view', ['record' => $b]), 'status' => FlightBookingStatus::for($b)];
                });
        }

        if (PackageBookingResource::canViewAny()) {
            PackageBookingResource::getEloquentQuery()
                ->where('status', 'confirmed')->whereNull('cancellation_requested_at')
                ->whereBetween('check_in', [today(), today()->addDays($days)])
                ->orderBy('check_in')->limit($limit)->get()
                ->each(function (Booking $b) use (&$trips) {
                    $trips[] = ['date' => Carbon::parse($b->check_in), 'icon' => '🧳', 'guest' => (string) $b->lead_guest_name,
                        'what' => ($b->package?->title ?? 'Package').' · '.$b->pax_adults.' '.((int) $b->pax_adults === 1 ? 'person' : 'people'),
                        'url' => PackageBookingResource::bookingUrl($b), 'status' => PackageBookingStatus::for($b)];
                });
        }

        if (\App\Filament\Resources\CabBookings\CabBookingResource::canViewAny()) {
            \App\Filament\Resources\CabBookings\CabBookingResource::getEloquentQuery()
                ->where('status', 'confirmed')->whereNull('cancellation_requested_at')
                ->whereBetween('cab_pickup_at', [today(), today()->addDays($days)->endOfDay()])
                ->orderBy('cab_pickup_at')->limit($limit)->get()
                ->each(function (Booking $b) use (&$trips) {
                    $trips[] = ['date' => $b->cab_pickup_at, 'icon' => '🚕', 'guest' => (string) $b->lead_guest_name,
                        'what' => 'Cab · '.$b->flight_route.' · '.$b->cab_pickup_at->format('g:i A'),
                        'url' => \App\Filament\Resources\CabBookings\CabBookingResource::getUrl('view', ['record' => $b]), 'status' => \App\Support\CabBookingStatus::for($b)];
                });
        }

        usort($trips, fn ($a, $b) => $a['date'] <=> $b['date']);

        return array_slice($trips, 0, $limit);
    }

    /**
     * Per-month totals for the last $months months (oldest first).
     *
     * @return array{labels: array<int, string>, hotel: array<int, float>, flight: array<int, float>, earning: array<int, float>, bookings: array<int, int>, enquiries: array<int, int>}
     */
    public static function monthly(int $months = 6): array
    {
        $out = ['labels' => [], 'hotel' => [], 'flight' => [], 'package' => [], 'cab' => [], 'insurance' => [], 'earning' => [], 'bookings' => [], 'enquiries' => []];

        for ($i = $months - 1; $i >= 0; $i--) {
            $start = now()->startOfMonth()->subMonths($i);
            $end = $start->copy()->endOfMonth();
            $month = fn () => self::sales()->whereBetween('created_at', [$start, $end]);

            $out['labels'][] = $start->format('M');
            $out['hotel'][] = round((float) $month()->whereNotIn('vertical', ['flight', 'package', 'cab', 'insurance'])->sum('total_amount'), 2);
            $out['cab'][] = round((float) $month()->where('vertical', 'cab')->sum('total_amount'), 2);
            $out['insurance'][] = round((float) $month()->where('vertical', 'insurance')->sum('total_amount'), 2);
            $out['flight'][] = round((float) $month()->where('vertical', 'flight')->sum('total_amount'), 2);
            $out['package'][] = round((float) $month()->where('vertical', 'package')->sum('total_amount'), 2);
            $out['earning'][] = round((float) $month()->sum('margin_amount'), 2);
            $out['bookings'][] = $month()->count();
            $out['enquiries'][] = Enquiry::whereBetween('created_at', [$start, $end])->count();
        }

        return $out;
    }

    /** Periods offered on the sales chart, key => label. */
    public const SALES_PERIODS = [
        '7d' => 'Last 7 days',
        '30d' => 'Last 30 days',
        '3m' => 'Last 3 months',
        '6m' => 'Last 6 months',
        '12m' => 'Last 12 months',
        'ytd' => 'This year',
    ];
    /**
     * Sales per type for the chart, by day (7/30 days), week (3 months) or
     * month — one query for the whole period, split into bars here.
     *
     * @return array{labels: array<int, string>, hotel: array<int, float>, flight: array<int, float>, package: array<int, float>, cab: array<int, float>, total: float}
     */
    public static function salesSeries(string $period): array
    {
        $buckets = [];
        $add = function (Carbon $start, Carbon $end, string $label) use (&$buckets) {
            $buckets[] = ['start' => $start, 'end' => $end, 'label' => $label];
        };

        switch ($period) {
            case '7d':
            case '30d':
                $days = $period === '7d' ? 7 : 30;
                for ($i = $days - 1; $i >= 0; $i--) {
                    $d = today()->subDays($i);
                    $add($d->copy(), $d->copy()->endOfDay(), $d->format($days === 7 ? 'D j' : 'j M'));
                }
                break;
            case '3m':
                $start = today()->subWeeks(12)->startOfWeek();
                while ($start->lte(today())) {
                    $add($start->copy(), $start->copy()->endOfWeek(), $start->format('j M'));
                    $start->addWeek();
                }
                break;
            default:
                $months = match ($period) { '12m' => 12, 'ytd' => now()->month, default => 6 };
                for ($i = $months - 1; $i >= 0; $i--) {
                    $m = now()->startOfMonth()->subMonths($i);
                    $add($m->copy(), $m->copy()->endOfMonth(), $m->format($months > 6 ? 'M y' : 'M'));
                }
        }

        $rows = self::sales()
            ->whereBetween('created_at', [$buckets[0]['start'], end($buckets)['end']])
            ->get(['created_at', 'vertical', 'total_amount']);

        $out = ['labels' => array_column($buckets, 'label'), 'total' => 0.0];
        foreach (['hotel', 'flight', 'package', 'cab', 'insurance'] as $type) {
            $out[$type] = array_fill(0, count($buckets), 0.0);
        }
        foreach ($rows as $row) {
            $type = in_array($row->vertical, ['flight', 'package', 'cab', 'insurance'], true) ? $row->vertical : 'hotel';
            foreach ($buckets as $i => $b) {
                if ($row->created_at->between($b['start'], $b['end'])) {
                    $out[$type][$i] = round($out[$type][$i] + (float) $row->total_amount, 2);
                    $out['total'] += (float) $row->total_amount;
                    break;
                }
            }
        }
        $out['total'] = round($out['total'], 2);

        return $out;
    }
}
