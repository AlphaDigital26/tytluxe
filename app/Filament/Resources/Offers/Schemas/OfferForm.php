<?php

namespace App\Filament\Resources\Offers\Schemas;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Illuminate\Support\HtmlString;
use Filament\Forms\Components\RichEditor;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use App\Models\Offer;

class OfferForm
{
    /**
     * The 4 canonical offer categories for a travel agency.
     * These match the filter tabs on the frontend offers page.
     */
    public static array $categories = [
        'flights'  => 'Flights',
        'hotels'   => 'Hotels',
        'cruises'  => 'Cruises',
        'packages' => 'Packages',
    ];

    public static function configure(Schema $schema): Schema
    {
        return $schema->components([

            Section::make('1. Basic Offer Details')
                ->description('What is this offer and where does it belong?')
                ->columnSpan('full')
                ->schema([
                    Grid::make(2)->schema([
                        Select::make('category_key')
                            ->label('Tab on the Offers page')
                            ->options(self::$categories)
                            ->helperText('Cruise offers are enquiry only: a promo code on them cannot be used online.')
                            ->required()
                            ->live()
                            ->native(false),

                        TextInput::make('sort_order')
                            ->label('Position in the list')
                            ->helperText('Use 1 to show first, 2 for second, etc.')
                            ->numeric()
                            ->default(10)
                            ->required(),

                        TextInput::make('title')
                            ->label('Headline (big gold text)')
                            ->helperText('E.g. "₹5,000 OFF" or "Luxury Maldives Escape"')
                            ->required()
                            ->columnSpan(2),

                        TextInput::make('subtitle')
                            ->label('Small Subtitle')
                            ->helperText('E.g. "INTERNATIONAL FLIGHTS" or "Limited Time Deal"')
                            ->columnSpan(2),
                    ]),
                ]),

            Section::make('2. Discount')
                ->description('Pick the kind of offer, then fill in the amounts. The preview shows what guests will see and get.')
                ->columnSpan('full')
                ->schema([
                    // Stored as is_upto + discount_type; picked with "Kind of offer".
                    Hidden::make('is_upto')->default(false),

                    ToggleButtons::make('offer_kind')
                        ->label('Kind of offer')
                        ->options([
                            'flat' => 'FLAT — a set discount',
                            'upto_pct' => 'UP TO — a % with a maximum',
                            'upto_amt' => 'UP TO ₹ — show a maximum, give a set amount',
                        ])
                        ->icons(['flat' => 'heroicon-o-tag', 'upto_pct' => 'heroicon-o-arrow-trending-up', 'upto_amt' => 'heroicon-o-gift'])
                        ->colors(['flat' => 'success', 'upto_pct' => 'warning', 'upto_amt' => 'danger'])
                        ->helperText(fn (Get $get) => match (self::kind($get)) {
                            'upto_pct' => 'E.g. 10% off, up to ₹2,000 — shown as "UP TO ₹2,000 OFF". Small bookings get 10%, big ones stop at ₹2,000.',
                            'upto_amt' => 'E.g. guests see "UP TO ₹100 OFF" and every booking gets ₹80 off. The real amount is shown to the guest at checkout.',
                            default => 'E.g. ₹500 off every booking ("FLAT ₹500 OFF"), or 10% off with no limit ("FLAT 10% OFF").',
                        })
                        ->afterStateHydrated(fn ($component, Get $get) => $component->state(
                            ! $get('is_upto') ? 'flat' : ($get('discount_type') === 'fixed' ? 'upto_amt' : 'upto_pct')
                        ))
                        ->afterStateUpdated(function ($state, Set $set) {
                            $set('is_upto', $state !== 'flat');
                            if ($state === 'upto_pct') {
                                $set('discount_type', 'percentage');
                            } elseif ($state === 'upto_amt') {
                                $set('discount_type', 'fixed');
                            }
                        })
                        ->dehydrated(false)
                        ->default('flat')
                        ->inline()
                        ->live()
                        ->required(),

                    Grid::make(3)->schema([
                        Select::make('discount_type')
                            ->label('Flat discount in')
                            ->options([
                                'fixed' => 'Rupees (₹)',
                                'percentage' => 'Percent (%)',
                            ])
                            ->default('fixed')
                            ->required()
                            ->live()
                            ->native(false)
                            ->visible(fn (Get $get) => self::kind($get) === 'flat')
                            // Hidden for UP TO, but "Kind of offer" sets it then: still save it.
                            ->dehydratedWhenHidden(),

                        TextInput::make('max_discount')
                            ->label(fn (Get $get) => self::kind($get) === 'upto_amt' ? 'Shown to guests: UP TO ₹' : 'Up to (maximum ₹)')
                            ->helperText(fn (Get $get) => self::kind($get) === 'upto_amt' ? 'E.g. 100 — the site shows "UP TO ₹100 OFF".' : 'The most a guest can save, e.g. 2000.')
                            ->numeric()
                            ->minValue(1)
                            ->prefix('₹')
                            ->required(fn (Get $get) => self::isUpto($get))
                            ->visible(fn (Get $get) => self::isUpto($get))
                            ->live(debounce: 500),

                        TextInput::make('discount_value')
                            ->label(fn (Get $get) => match (self::kind($get)) {
                                'upto_amt' => 'Guest actually gets (₹)',
                                default => self::isPercent($get) ? 'Discount (%)' : 'Discount (₹)',
                            })
                            ->helperText(fn (Get $get) => match (self::kind($get)) {
                                'upto_pct' => 'E.g. 10 for 10% of the booking.',
                                'upto_amt' => 'E.g. 80 — every booking gets ₹80 off. Not more than the "UP TO" amount.',
                                default => self::isPercent($get) ? 'E.g. 10 for 10% off.' : 'E.g. 500 for ₹500 off.',
                            })
                            ->lte(fn (Get $get) => self::kind($get) === 'upto_amt' && (float) $get('max_discount') > 0 ? 'max_discount' : null)
                            ->validationMessages(['lte' => 'The amount the guest gets can\'t be more than the "UP TO" amount shown.'])
                            ->prefix(fn (Get $get) => self::isPercent($get) ? null : '₹')
                            ->suffix(fn (Get $get) => self::isPercent($get) ? '%' : null)
                            ->numeric()
                            ->minValue(1)
                            ->maxValue(fn (Get $get) => self::isPercent($get) ? 100 : 1000000)
                            ->required()
                            ->live(debounce: 500),

                        TextInput::make('min_order_value')
                            ->label('Minimum booking (₹, optional)')
                            ->helperText('E.g. 5000: the code works only on bookings of ₹5,000 or more.')
                            ->numeric()
                            ->minValue(0)
                            ->prefix('₹')
                            ->nullable()
                            ->live(debounce: 500),
                    ]),

                    Placeholder::make('preview')
                        ->label('Preview')
                        ->content(fn (Get $get) => self::preview($get)),
                ]),

            Section::make('3. Who Can Use the Code')
                ->description('Limits checked when a guest applies the promo code.')
                ->columnSpan('full')
                ->schema([
                    Grid::make(2)->schema([
                        TextInput::make('usage_limit')
                            ->label('Total uses (optional)')
                            ->helperText('E.g. 100: the first 100 bookings get it. Empty = unlimited.')
                            ->numeric()
                            ->minValue(1)
                            ->nullable(),

                        TextInput::make('per_user_limit')
                            ->label('Uses per guest (optional)')
                            ->helperText('E.g. 1: each guest can use it once. Empty = unlimited.')
                            ->numeric()
                            ->minValue(1)
                            ->default(1)
                            ->nullable(),

                        Toggle::make('first_booking_only')
                            ->label('First booking only')
                            ->helperText('Only guests who have never booked with you before.'),

                        Select::make('flight_scope')
                            ->label('Which flights')
                            ->options([
                                'all' => 'All flights',
                                'domestic' => 'Domestic (within India) only',
                                'international' => 'International only',
                            ])
                            ->default('all')
                            ->required()
                            ->native(false)
                            ->visible(fn (Get $get) => $get('category_key') === 'flights'),
                    ]),
                ]),

            Section::make('4. Description & Terms')
                ->description('Provide the details of the offer.')
                ->columnSpan('full')
                ->schema([
                    Grid::make(3)->schema([
                        TextInput::make('destination')
                            ->label('Destination (Optional)')
                            ->placeholder('E.g. Maldives'),

                        TextInput::make('duration')
                            ->label('Duration (Optional)')
                            ->placeholder('E.g. 5 Nights / 6 Days'),

                        TextInput::make('display_price')
                            ->label('Price (Optional)')
                            ->placeholder('E.g. ₹45,000 / person'),
                    ]),

                    Textarea::make('description')
                        ->label('Short Description')
                        ->helperText('Keep it brief to fit on the coupon card.')
                        ->rows(3)
                        ->nullable(),

                    RichEditor::make('terms_and_conditions')
                        ->label('Terms & Conditions (Optional)')
                        ->helperText('If you add terms, a clickable "*T&Cs apply" link will appear.')
                        ->toolbarButtons(['bold', 'italic', 'bulletList', 'orderedList', 'link'])
                        ->nullable(),
                ]),

            Section::make('5. Promo Code & Call-to-Action')
                ->description('How do customers claim this offer?')
                ->columnSpan('full')
                ->schema([
                    Grid::make(2)->schema([
                        TextInput::make('promo_code')
                            ->label('Promo Code')
                            ->helperText('E.g. "SUMMER20" (saved in capitals; guests can type it either way). If left blank, it will show an "ENQUIRE" button instead.')
                            ->nullable()
                            ->unique(ignoreRecord: true),

                        TextInput::make('enquire_link')
                            ->label('Send enquiries to this link instead (optional)')
                            ->helperText('Leave blank and the Enquire button opens WhatsApp with your usual number.')
                            ->url()
                            ->nullable(),
                    ]),
                ]),

            Section::make('6. Status & Expiry')
                ->description('When should this offer be shown?')
                ->columnSpan('full')
                ->schema([
                    Grid::make(2)->schema([
                        DatePicker::make('valid_to')
                            ->label('Expiry Date')
                            ->helperText('After this date, the offer will automatically disappear.')
                            ->native(false)
                            ->required(),

                        DatePicker::make('valid_from')
                            ->label('Start Date (Optional)')
                            ->native(false)
                            ->default(now()),
                    ]),

                    Grid::make(2)->schema([
                        Toggle::make('coming_soon')
                            ->label('Mark as "Coming Soon"')
                            ->helperText('Shows a "Dropping Soon" label instead of the code.'),

                        Toggle::make('show_in_popup')
                            ->label('Show in the welcome pop-up')
                            ->helperText('The pop-up shows one offer: the ticked one with the lowest "Position in the list". All ticked offers rotate in the corner ad.'),

                        Toggle::make('is_active')
                            ->label('Offer is Active')
                            ->helperText('Turn off to hide this offer immediately.')
                            ->default(true),
                    ]),
                ]),

        ]);
    }

    /** flat | upto_pct | upto_amt */
    private static function kind(Get $get): string
    {
        return $get('offer_kind') ?: (! $get('is_upto') ? 'flat' : ($get('discount_type') === 'fixed' ? 'upto_amt' : 'upto_pct'));
    }

    private static function isUpto(Get $get): bool
    {
        return self::kind($get) !== 'flat';
    }

    private static function isPercent(Get $get): bool
    {
        return match (self::kind($get)) {
            'upto_pct' => true,
            'upto_amt' => false,
            default => $get('discount_type') === 'percentage',
        };
    }

    /** "FLAT ₹500 OFF" plus what a guest saves on a few booking amounts. */
    private static function preview(Get $get): HtmlString|string
    {
        if ((float) $get('discount_value') <= 0) {
            return 'Enter the discount to see the preview.';
        }

        $offer = new Offer([
            'is_upto' => self::isUpto($get),
            'discount_type' => self::isPercent($get) ? 'percentage' : 'fixed',
            'discount_value' => (float) $get('discount_value'),
            'max_discount' => self::isUpto($get) ? (float) $get('max_discount') : null,
            'min_order_value' => (float) $get('min_order_value'),
        ]);

        $examples = collect([5000, 15000, 50000])->map(function ($amount) use ($offer) {
            $off = $offer->calculateAppliedDiscount($amount);

            return 'On a ₹'.number_format($amount).' booking: '.($off > 0 ? '<b>₹'.number_format($off).' off</b>' : 'no discount (below minimum)');
        })->implode('<br>');

        return new HtmlString(
            '<span style="display:inline-block;padding:4px 12px;border-radius:8px;background:#fde8e6;color:#b3261e;font-weight:800;letter-spacing:.04em">'
            .e($offer->discount_label).'</span>'
            .($offer->discount_detail ? ' <span style="color:#6b7280">('.e($offer->discount_detail).')</span>' : '')
            .(self::kind($get) === 'upto_amt' ? ' <span style="color:#6b7280">(every booking gets ₹'.number_format((float) $get('discount_value')).' off)</span>' : '')
            .'<div style="margin-top:8px;font-size:13px;line-height:1.7">'.$examples.'</div>'
            .'<div style="margin-top:4px;font-size:12px;color:#6b7280">The discount is never more than our margin on the booking.</div>'
        );
    }
}
