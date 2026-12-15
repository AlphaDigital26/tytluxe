<?php

namespace App\Filament\Resources\Offers\Schemas;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\RichEditor;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Schemas\Components\Utilities\Get;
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

            Section::make('2. Discount Details')
                ->description('Configure how the discount is calculated.')
                ->columnSpan('full')
                ->schema([
                    Grid::make(2)->schema([
                        Select::make('discount_type')
                            ->label('Discount Type')
                            ->options([
                                'percentage' => 'Percentage (%)',
                                'fixed'      => 'Fixed Amount (₹)',
                            ])
                            ->default('percentage')
                            ->required()
                            ->live()
                            ->native(false),

                        TextInput::make('discount_value')
                            ->label(fn (Get $get) => $get('discount_type') === 'percentage' ? 'Discount (%)' : 'Discount (₹)')
                            ->helperText('E.g. 10 for 10%, or 1000 for ₹1,000')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(fn (Get $get) => $get('discount_type') === 'percentage' ? 100 : 1000000)
                            ->required()
                            ->live(debounce: 500),

                        TextInput::make('max_discount')
                            ->label('Maximum discount (₹, optional)')
                            ->helperText('Caps a % discount, e.g. 10% up to ₹2,000. Leave empty for no cap.')
                            ->numeric()
                            ->minValue(0)
                            ->prefix('₹')
                            ->nullable()
                            ->visible(fn (Get $get) => $get('discount_type') === 'percentage')
                            ->live(debounce: 500),

                        TextInput::make('min_order_value')
                            ->label('Minimum booking amount (₹, optional)')
                            ->helperText('E.g. 50000: the code works only on bookings of ₹50,000 or more.')
                            ->numeric()
                            ->minValue(0)
                            ->prefix('₹')
                            ->nullable(),

                        Toggle::make('is_upto')
                            ->label('Show as "Up to …" on the Offers page')
                            ->helperText('Only changes the wording, e.g. "Up to 10% OFF". The discount itself is always the same for the same booking.')
                            ->visible(fn (Get $get) => $get('discount_type') === 'percentage'),

                        Placeholder::make('preview')
                            ->label('Guests will see')
                            ->content(fn (Get $get) => (new Offer([
                                'discount_type' => $get('discount_type'),
                                'discount_value' => (float) $get('discount_value'),
                                'max_discount' => $get('discount_type') === 'percentage' ? (float) $get('max_discount') : null,
                                'is_upto' => (bool) $get('is_upto'),
                            ]))->discount_label),
                    ]),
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
                            ->helperText('Shown to visitors when they open the website (once a day). Up to 3 offers.'),

                        Toggle::make('is_active')
                            ->label('Offer is Active')
                            ->helperText('Turn off to hide this offer immediately.')
                            ->default(true),
                    ]),
                ]),

        ]);
    }
}
