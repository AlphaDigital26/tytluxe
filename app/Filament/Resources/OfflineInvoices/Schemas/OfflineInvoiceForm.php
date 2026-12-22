<?php

namespace App\Filament\Resources\OfflineInvoices\Schemas;

use App\Models\OfflineInvoice;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;

/** The "New offline invoice" form, in plain words for the team. */
class OfflineInvoiceForm
{
    public static function configure(Schema $schema): Schema
    {
        $money = fn (string $name, string|\Closure $label) => TextInput::make($name)->label($label)->prefix('₹')->numeric()->minValue(0)->default(0)->live(onBlur: true)
            // A cleared box saves as 0, not NULL (the columns don't allow NULL).
            ->dehydrateStateUsing(fn ($state) => blank($state) ? 0 : $state);

        return $schema->components([
            Section::make('1. What was booked')
                ->columnSpanFull()
                ->schema([
                    Grid::make(2)->schema([
                        Radio::make('type')
                            ->label('Invoice for')
                            ->options(['hotel' => '🏨 Hotel stay', 'flight' => '✈️ Flight ticket'])
                            ->inline()
                            ->default('hotel')
                            ->required()
                            ->live()
                            ->disabledOn('edit'),
                        DatePicker::make('invoice_date')
                            ->label('Invoice date')
                            ->default(now())
                            ->native(false)
                            ->displayFormat('j M Y')
                            ->required()
                            ->disabledOn('edit'),
                    ]),
                ]),

            Section::make('2. Customer (billed to)')
                ->columnSpanFull()
                ->schema([
                    Grid::make(3)->schema([
                        TextInput::make('customer_name')->label('Customer name')->required()->maxLength(120),
                        TextInput::make('customer_phone')->label('Phone')->tel()->maxLength(20),
                        TextInput::make('customer_email')->label('Email')->email()->maxLength(120)
                            ->helperText('Needed to email the invoice.'),
                    ]),
                    Textarea::make('customer_address')->label('Address (optional)')->rows(2)->maxLength(500),
                    Grid::make(2)->schema([
                        TextInput::make('company_name')->label('Company name (optional)')
                            ->helperText('For business travel: the invoice is billed to the company.')->maxLength(150),
                        TextInput::make('company_gstin')->label('Company GSTIN (optional)')
                            ->maxLength(15)->regex('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/i')
                            ->validationMessages(['regex' => 'That doesn\'t look like a GSTIN (15 characters, e.g. 24ABCDE1234F1Z5).'])
                            ->dehydrateStateUsing(fn ($state) => $state ? strtoupper(trim($state)) : null),
                    ]),
                ]),

            Section::make('3. Hotel stay')
                ->columnSpanFull()
                ->visible(fn (Get $get) => $get('type') === 'hotel')
                ->schema([
                    Grid::make(3)->schema([
                        TextInput::make('details.hotel_name')->label('Hotel name')->required(fn (Get $get) => $get('type') === 'hotel')->columnSpan(2),
                        TextInput::make('details.city')->label('City'),
                        DatePicker::make('details.check_in')->label('Check-in')->native(false)->displayFormat('j M Y')->required(fn (Get $get) => $get('type') === 'hotel'),
                        DatePicker::make('details.check_out')->label('Check-out')->native(false)->displayFormat('j M Y')->required(fn (Get $get) => $get('type') === 'hotel')
                            ->after('details.check_in'),
                        TextInput::make('details.room_type')->label('Room type')->placeholder('e.g. Deluxe King'),
                        TextInput::make('details.rooms')->label('Rooms')->numeric()->minValue(1)->default(1),
                        TextInput::make('details.meal_plan')->label('Meal plan')->placeholder('e.g. Breakfast included'),
                        TextInput::make('details.confirmation_no')->label('Hotel confirmation no. (optional)'),
                    ]),
                ]),

            Section::make('3. Flight')
                ->columnSpanFull()
                ->visible(fn (Get $get) => $get('type') === 'flight')
                ->schema([
                    Grid::make(3)->schema([
                        Select::make('details.trip_type')->label('Trip')->native(false)
                            ->options(['oneway' => 'One way', 'return' => 'Round trip', 'multicity' => 'Multi-city'])->default('oneway')->live(),
                        TextInput::make('details.from')->label('From')->placeholder('e.g. Delhi (DEL)')->required(fn (Get $get) => $get('type') === 'flight'),
                        TextInput::make('details.to')->label('To')->placeholder('e.g. Mumbai (BOM)')->required(fn (Get $get) => $get('type') === 'flight'),
                        DatePicker::make('details.departure_date')->label('Departure date')->native(false)->displayFormat('j M Y')->required(fn (Get $get) => $get('type') === 'flight'),
                        DatePicker::make('details.return_date')->label('Return date')->native(false)->displayFormat('j M Y')
                            ->visible(fn (Get $get) => $get('details.trip_type') === 'return'),
                        TextInput::make('details.airline')->label('Airline')->placeholder('e.g. IndiGo'),
                        TextInput::make('details.flight_numbers')->label('Flight number(s)')->placeholder('e.g. 6E 2134, 6E 2135'),
                        Select::make('details.cabin')->label('Class')->native(false)
                            ->options(['Economy' => 'Economy', 'Premium Economy' => 'Premium Economy', 'Business' => 'Business', 'First' => 'First'])->default('Economy'),
                        TextInput::make('details.pnr')->label('Airline PNR')->maxLength(20),
                    ]),
                ]),

            Section::make('4. Travellers')
                ->columnSpanFull()
                ->schema([
                    Repeater::make('travellers')
                        ->hiddenLabel()
                        ->schema([
                            TextInput::make('name')->label('Full name')->required()->columnSpan(2),
                            Select::make('kind')->label('Type')->native(false)
                                ->options(['Adult' => 'Adult', 'Child' => 'Child', 'Infant' => 'Infant'])->default('Adult'),
                            TextInput::make('ticket_no')->label('Ticket no. (optional)')
                                ->visible(fn (Get $get) => $get('../../type') === 'flight'),
                            TextInput::make('room')->label('Room no.')->numeric()->minValue(1)->default(1)
                                ->helperText('Guests in the same room share a line on the invoice.')
                                ->visible(fn (Get $get) => $get('../../type') !== 'flight'),
                        ])
                        ->columns(4)
                        ->defaultItems(1)
                        ->minItems(1)
                        ->addActionLabel('Add traveller')
                        ->live()
                        ->reorderable(false),
                ]),

            Section::make('5. Charges')
                ->description('Same rules as the website. Hotels: your markup is a % of the hotel price including its taxes; GST on the markup is 5% when that price per room per night is below ₹7,500, else 18%. Flights: type your markup per passenger with its 5% GST included (e.g. ₹250). Payment charges are worked out so that, after Razorpay takes its % of the whole payment, you still receive everything due. Hotel invoices show "Room Charges" (exactly the hotel price you type) and "Taxes & Fees" (hotel taxes + markup + GST + payment charges); flight invoices show "Air Fare" (fare + markup) and "Taxes & Fees". The step-by-step working is under "Invoice total". Management Fee lines are typed by you, printed as "incl. above", and never change the price.')
                ->columnSpanFull()
                ->schema([
                    Grid::make(4)->schema([
                        $money('supplier_amount', fn (Get $get) => $get('type') === 'flight' ? 'Air fare — base (excl. taxes)' : 'Hotel price — base (excl. taxes)')->required(),
                        $money('supplier_taxes', fn (Get $get) => $get('type') === 'flight' ? 'Airline taxes & fees' : 'Hotel taxes'),
                        TextInput::make('markup_percent')->label('Your markup')->suffix('% of base')->numeric()->minValue(0)->maxValue(100)->default(10)
                            ->live(onBlur: true)
                            ->visible(fn (Get $get) => $get('type') !== 'flight')
                            ->required(fn (Get $get) => $get('type') !== 'flight'),
                        $money('markup_per_passenger', 'Your markup per passenger (₹, incl. GST)')
                            ->helperText(fn (Get $get) => 'E.g. ₹250 × '.OfflineInvoice::passengerCount($get('travellers')).' passenger(s) = ₹'.number_format(250 * OfflineInvoice::passengerCount($get('travellers'))).' added to the fare.')
                            ->visible(fn (Get $get) => $get('type') === 'flight')
                            ->required(fn (Get $get) => $get('type') === 'flight'),
                        $money('discount', 'Discount'),
                        TextInput::make('payment_charges_percent')->label('Payment charges')->suffix('% of total')
                            ->numeric()->minValue(0)->maxValue(100)->step(0.01)->default(0)->live(onBlur: true)
                            ->helperText('Razorpay / card / UPI charge passed on to the customer, e.g. 2.36. Added to "Taxes & Fees".'),
                    ]),
                    Grid::make(4)->schema([
                        TextInput::make('management_fee_line')->label('Management Fee (shown on invoice)')->prefix('₹')->numeric()->minValue(0)
                            ->helperText('Printed as "incl. above". Not added to the price.'),
                        TextInput::make('management_fee_tax_line')->label('Management Fee Tax (shown on invoice)')->prefix('₹')->numeric()->minValue(0)
                            ->helperText('Printed as "incl. above". Not added to the price.'),
                    ]),
                    Placeholder::make('totals')
                        ->label('Invoice total')
                        ->content(function (Get $get, ?OfflineInvoice $record) {
                            $flight = $get('type') === 'flight';
                            $pax = OfflineInvoice::passengerCount($get('travellers'));
                            $markupPct = $get('markup_percent') !== null && $get('markup_percent') !== '' ? (float) $get('markup_percent') : null;
                            $chargesPct = (float) $get('payment_charges_percent');
                            $discount = (float) $get('discount');
                            $version = (int) ($record?->pricing_version ?? 2);
                            $t = OfflineInvoice::calculate($get('type'), (array) $get('details'), (float) $get('supplier_amount'), (float) $get('supplier_taxes'),
                                $markupPct, (float) $get('markup_per_passenger') * $pax, $discount, $chargesPct, $version);
                            $r = fn ($v) => '₹'.number_format((float) $v, 2);
                            $p = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.').'%';
                            $earning = $flight ? $t['markup'] - $t['gst'] : $t['markup'];

                            // The working, step by step, for the team only.
                            $rows = [];
                            $rows[] = [$flight ? 'Airline price (fare + taxes)' : 'Hotel price (base + taxes)', $r($t['markupOn']), $flight ? '' : 'What we pay the hotel'];
                            if ($flight) {
                                $rows[] = ['+ Your markup (incl. 5% GST)', $r($t['markup']), $r((float) $get('markup_per_passenger')).' × '.$pax.' passenger'.($pax === 1 ? '' : 's')];
                                $rows[] = ['&nbsp;&nbsp;of which your earning', $r($earning), 'markup ÷ 1.05'];
                                $rows[] = ['&nbsp;&nbsp;of which GST (5%)', $r($t['gst']), 'paid to the government'];
                            } else {
                                $rows[] = ['+ Your markup ('.$p($markupPct ?? 0).')', $r($t['markup']), $p($markupPct ?? 0).' of '.$r($t['markupOn']).($version < 2 ? ' (old invoice: of base only)' : '')];
                                $rows[] = ['+ GST on markup ('.$p($t['gstRate']).')', $r($t['gst']), $version < 2 ? 'old invoice rule'
                                    : 'hotel price per room-night '.$r($t['perRoomNight']).' ('.$t['roomNights'].' room-night'.($t['roomNights'] === 1 ? '' : 's').') is '.($t['gstRate'] < 18 ? 'below' : 'at or above').' ₹7,500 → '.$p($t['gstRate'])];
                            }
                            if ($discount > 0) {
                                $rows[] = ['− Discount', '−'.$r($discount), 'comes out of your markup'];
                            }
                            $rows[] = ['<strong>= Amount we must receive</strong>', '<strong>'.$r($t['due']).'</strong>', ''];
                            if ($t['paymentCharges'] > 0) {
                                $rows[] = ['+ Payment charges', $r($t['paymentCharges']), $version >= 2
                                    ? $r($t['due']).' ÷ (1 − '.$p($chargesPct).') − '.$r($t['due']).'. Razorpay takes '.$p($chargesPct).' of the whole '.$r($t['total']).' the customer pays ('.$r(round($t['total'] * $chargesPct / 100, 2)).'), so dividing leaves us the full '.$r($t['due']).'. Multiplying ('.$r($t['due']).' × '.$p($chargesPct).') would leave us short.'
                                    : $p($chargesPct).' of '.$r($t['due']).' (old invoice rule)'];
                            }
                            $rows[] = ['<strong>= Customer pays</strong>', '<strong>'.$r($t['total']).'</strong>', ''];

                            $table = '<table style="width:100%;margin-top:8px;font-size:0.85rem;border-collapse:collapse">';
                            foreach ($rows as [$label, $amount, $note]) {
                                $table .= '<tr style="border-top:1px solid rgba(127,127,127,.2)"><td style="padding:4px 8px 4px 0;white-space:nowrap">'.$label.'</td>'
                                    .'<td style="padding:4px 8px;text-align:right;white-space:nowrap">'.$amount.'</td>'
                                    .'<td style="padding:4px 0 4px 8px;color:#6b7280">'.$note.'</td></tr>';
                            }
                            $table .= '</table>';

                            return new HtmlString('<span style="font-size:1.25rem;font-weight:700">'.$r($t['total']).'</span>'
                                .'<div style="color:#6b7280;margin-top:4px">Customer sees: '.($flight ? 'Air Fare ' : 'Room Charges ').$r($t['basePrice']).' · Taxes &amp; Fees '.$r($t['taxesAndFees'])
                                .($discount > 0 ? ' · Discount −'.$r($discount) : '').'</div>'
                                .'<div style="color:#16a34a;margin-top:6px;font-weight:600">Only you see: how this price is worked out</div>'
                                .$table
                                .'<div style="color:#16a34a;margin-top:6px">Your earning (before GST): '.$r(max(0, $earning - $discount)).($discount > 0 ? ' (markup '.$r($earning).' − discount '.$r($discount).')' : '').'</div>');
                        }),
                ]),

            Section::make('6. Payment received')
                ->columnSpanFull()
                ->schema([
                    Grid::make(3)->schema([
                        Select::make('payment_status')->label('Payment')->native(false)
                            ->options(['paid' => 'Paid in full', 'partly_paid' => 'Partly paid', 'unpaid' => 'Not paid yet'])
                            ->default('paid')->required()->live(),
                        TextInput::make('amount_paid')->label('Amount received')->prefix('₹')->numeric()->minValue(0)
                            ->visible(fn (Get $get) => $get('payment_status') === 'partly_paid')
                            ->required(fn (Get $get) => $get('payment_status') === 'partly_paid'),
                        Select::make('payment_mode')->label('Paid by')->native(false)->options(OfflineInvoice::PAYMENT_MODES)
                            ->visible(fn (Get $get) => $get('payment_status') !== 'unpaid'),
                        DatePicker::make('payment_date')->label('Payment date')->native(false)->displayFormat('j M Y')->default(now())
                            ->visible(fn (Get $get) => $get('payment_status') !== 'unpaid'),
                        TextInput::make('payment_reference')->label('Payment reference (UTR / transaction ID)')->maxLength(100)
                            ->visible(fn (Get $get) => $get('payment_status') !== 'unpaid'),
                    ]),
                    Textarea::make('notes')->label('Note printed on the invoice (optional)')->rows(2)->maxLength(500),
                ]),
        ]);
    }
}
